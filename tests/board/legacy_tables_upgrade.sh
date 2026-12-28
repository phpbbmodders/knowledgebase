#!/usr/bin/bash
#
# Knowledge Base extension for the phpBB Forum Software package
#
# @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
# @license GNU General Public License, version 2 (GPL-2.0)
#
# Upgrade a board from a build that still used the kb_* table names to this
# checkout, the way an admin does, and check that nothing was lost.
#
# For each phpBB branch and database: build a disposable board with
# seed-forum, enable the OLD build and seed it with seed-forum's Knowledge
# Base fixtures, take a fingerprint of every table (table_snapshot.php),
# disable it, swap in the NEW checkout and enable it. Then check that every
# table has the same rows under its new name, no old table is left and the
# kb_legacy_tables setting is gone, and run phpbb-test-board's feature check
# (adds a category and an article, so new ids must follow the copied ones;
# then disable, purge and enable again).
#
# Boards are rebuilt from scratch on every run. Database containers are
# bound to 127.0.0.1 and removed afterwards.
#
# Exit status: 0 when every case passed, 1 when any failed, 2 for bad input.

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
NEW_CHECKOUT="$(cd "$SCRIPT_DIR/../.." && pwd)"
REPOS_DIR="$(cd "$NEW_CHECKOUT/.." && pwd)"
OLD_CHECKOUT=""
BRANCHES="3.3,master"
DATABASES="sqlite,mysql,mariadb,postgres,mssql"
# Not under ~/.cache: phpBB hides PHP warnings from files with "cache" in their path
WORK_DIR="$HOME/.local/share/phpbb-release-tools/kb-legacy-tables"
SEED_FORUM="$REPOS_DIR/seed-forum"
RELEASE_TOOLS="$REPOS_DIR/phpbb-release-tools"
BASE_PORT=8170
KEEP=0

usage() {
	cat <<'EOF'
Usage: bash legacy_tables_upgrade.sh -o OLD_CHECKOUT [options]

Upgrade boards from an older Knowledge Base build (kb_* tables) to this
checkout and check every table came across.

Options:
  -o, --old DIR           checkout of the older build to upgrade from (required),
                          e.g. a worktree of the last release
  -n, --new DIR           checkout to upgrade to (default: this checkout)
  -b, --branches LIST     phpBB branches, comma-separated (default: 3.3,master)
  -d, --databases LIST    databases, comma-separated (default: sqlite,mysql,mariadb,postgres,mssql)
  -w, --work-dir DIR      where boards, configs and logs go
                          (default: ~/.local/share/phpbb-release-tools/kb-legacy-tables)
  -s, --seed-forum DIR    seed-forum checkout (default: seed-forum beside this repository)
  -r, --release-tools DIR phpbb-release-tools checkout (default: beside this repository)
  -p, --base-port PORT    first board port; each board gets the next one (default: 8170)
  -k, --keep              leave each board's extension mounted and database container
                          running afterwards, to look into a failure
  -h, --help              show this help and exit
EOF
}

die() {
	echo "Error: $*" >&2
	exit 2
}

if [ $# -eq 0 ]; then
	usage
	exit 0
fi
while [ $# -gt 0 ]; do
	case "$1" in
		-o|--old) OLD_CHECKOUT="${2:?}"; shift 2 ;;
		-n|--new) NEW_CHECKOUT="${2:?}"; shift 2 ;;
		-b|--branches) BRANCHES="${2:?}"; shift 2 ;;
		-d|--databases) DATABASES="${2:?}"; shift 2 ;;
		-w|--work-dir) WORK_DIR="${2:?}"; shift 2 ;;
		-s|--seed-forum) SEED_FORUM="${2:?}"; shift 2 ;;
		-r|--release-tools) RELEASE_TOOLS="${2:?}"; shift 2 ;;
		-p|--base-port) BASE_PORT="${2:?}"; shift 2 ;;
		-k|--keep) KEEP=1; shift ;;
		-h|--help) usage; exit 0 ;;
		*) die "unknown argument $1 (see --help)" ;;
	esac
done

[ -n "$OLD_CHECKOUT" ] || die "--old is required"
OLD_CHECKOUT="$(cd "$OLD_CHECKOUT" && pwd)" || die "no such directory: $OLD_CHECKOUT"
NEW_CHECKOUT="$(cd "$NEW_CHECKOUT" && pwd)" || die "no such directory: $NEW_CHECKOUT"
for checkout in "$OLD_CHECKOUT" "$NEW_CHECKOUT"; do
	[ -f "$checkout/config/tables.yml" ] || die "$checkout is not a Knowledge Base checkout"
done
grep -q "pmkb_" "$OLD_CHECKOUT/config/tables.yml" && die "$OLD_CHECKOUT already uses the pmkb_* names"
[ -f "$SEED_FORUM/bin/seed-forum.py" ] || die "$SEED_FORUM is not a seed-forum checkout"
[ -f "$RELEASE_TOOLS/phpbb-test-board/feature_checks.py" ] || die "$RELEASE_TOOLS is not a phpbb-release-tools checkout"
[[ "$BASE_PORT" =~ ^[0-9]+$ ]] || die "--base-port must be a number"
command -v jq > /dev/null || die "jq is required"

mkdir -p "$WORK_DIR"
IFS=, read -r -a branch_list <<< "$BRANCHES"
IFS=, read -r -a database_list <<< "$DATABASES"

# One seed-forum config: the board with the given extension checkout and seeds.
write_config() {
	local file="$1" root="$2" branch="$3" database="$4" port="$5" source="$6" seeds="$7"
	{
		echo "# Written by knowledgebase tests/board/legacy_tables_upgrade.sh; rewritten on every run."
		echo "board:"
		echo "  root: '$root'"
		echo "  phpbb_branch: '$branch'"
		echo "  database: $database"
		echo "  server_name: localhost"
		echo "  server_port: '$port'"
		echo "  seeds:"
		echo "    - bin/seed-standard-fixtures.php"
		echo "styles: {}"
		echo "extensions:"
		echo "  knowledgebase:"
		echo "    source: '$source'"
		if [ -n "$seeds" ]; then
			echo "    seeds:"
			echo "      - $seeds"
		else
			echo "    seeds: []"
		fi
	} > "$file"
}

# Compare two snapshots; print one line per finding and return 1 on any.
compare_snapshots() {
	local before="$1" after="$2" problems
	problems="$(jq -r --slurpfile after "$after" '
		. as $before
		| ($before.tables | keys[]) as $key
		| $before.tables[$key] as $old
		| $after[0].tables[$key] as $new
		| if $new == null then "missing after the upgrade: \($key)"
		  elif $old.rows != $new.rows then "\($old.table) -> \($new.table): \($old.rows) rows before, \($new.rows) after"
		  elif $old.hash != $new.hash then "\($old.table) -> \($new.table): same row count, different content"
		  else empty end' "$before")"
	problems+="$(jq -r '
		(.tables[] | select(.table | test("_pmkb_") | not) | "\n not renamed: \(.table)"),
		(.old_tables[] | "\n old table left: \(.)"),
		(if .flag != null then "\n kb_legacy_tables setting left: \(.flag)" else empty end)' "$after")"
	problems+="$(jq -r '(.tables[] | select(.table | test("_kb_") | not) | "\n the old build did not use kb_ names: \(.table)")' "$before")"
	if [ -n "$problems" ]; then
		printf '%s\n' "$problems" | sed '/^ *$/d; s/^ */   FAIL /'
		return 1
	fi
	local total
	total="$(jq '[.tables[].rows] | add' "$after")"
	echo "   ok: 17 tables, $total rows, every row the same under its new name; no kb_* table or setting left"
}

summary=()
failed=0
port="$BASE_PORT"
for branch in "${branch_list[@]}"; do
	for database in "${database_list[@]}"; do
		name="${branch//./}-$database"
		root="$WORK_DIR/boards/$name"
		old_config="$WORK_DIR/$name-old.yml"
		new_config="$WORK_DIR/$name-new.yml"
		log="$WORK_DIR/$name.log"
		before="$WORK_DIR/$name-before.json"
		after="$WORK_DIR/$name-after.json"
		if ss -ltn | grep -q ":$port "; then
			echo "== $name: port $port is in use; skipping" >&2
			summary+=("$name: SKIPPED (port $port in use)")
			failed=1
			port=$((port + 1))
			continue
		fi
		mkdir -p "$root"
		write_config "$old_config" "$root" "$branch" "$database" "$port" "$OLD_CHECKOUT" "bin/seed-kb-fixtures.php"
		write_config "$new_config" "$root" "$branch" "$database" "$port" "$NEW_CHECKOUT" ""
		: > "$log"
		# On MSSQL boards seed-forum runs PHP in a container that sees only the
		# board's folder, so the snapshot script goes there. It is copied after
		# --reset, which refuses a folder that holds anything but phpBB.
		snapshot="$root/kb_table_snapshot.php"
		result="passed"
		echo "== $name: board with the old build, seeded (log: $log)"
		if ! python3 "$SEED_FORUM/bin/seed-forum.py" --config "$old_config" --reset >> "$log" 2>&1 \
				|| ! cp "$NEW_CHECKOUT/tests/board/table_snapshot.php" "$snapshot" 2>> "$log"; then
			tail -15 "$log" | sed 's/^/   /'
			result="BUILD FAILED"
		elif ! python3 "$SEED_FORUM/bin/board-php.py" "$root" "$snapshot" "$root" > "$before" 2>> "$log"; then
			result="SNAPSHOT FAILED"
		else
			echo "== $name: disable, swap in the new checkout, enable"
			if ! python3 "$SEED_FORUM/bin/seed-forum.py" --config "$old_config" --disable >> "$log" 2>&1 \
					|| ! python3 "$SEED_FORUM/bin/seed-forum.py" --config "$new_config" --remount --enable >> "$log" 2>&1; then
				tail -15 "$log" | sed 's/^/   /'
				result="UPGRADE FAILED"
			elif ! python3 "$SEED_FORUM/bin/board-php.py" "$root" "$snapshot" "$root" > "$after" 2>> "$log"; then
				result="SNAPSHOT FAILED"
			else
				compare_snapshots "$before" "$after" | tee -a "$log" || result="TABLES DIFFER"
				echo "== $name: feature check on the upgraded board"
				if ! "$RELEASE_TOOLS/phpbb-test-board/feature_checks.py" "$NEW_CHECKOUT" --seed-board "$root" --port "$port" \
						--seed-forum "$SEED_FORUM" 2>&1 | tee -a "$log"; then
					result="FEATURE CHECK FAILED"
				fi
			fi
		fi
		[ "$result" = passed ] || failed=1
		summary+=("$name: $result")
		rm -f "$snapshot"
		if [ "$KEEP" = 1 ]; then
			echo "   kept: board $root on port $port (unmount with seed-forum.py --config $new_config --unmount)"
		else
			python3 "$SEED_FORUM/bin/seed-forum.py" --config "$new_config" --unmount >> "$log" 2>&1 \
				|| echo "   Warning: could not unmount the extension from $root; see $log" >&2
			if [ "$database" != sqlite ]; then
				python3 "$SEED_FORUM/bin/db-container.py" stop "$root" >> "$log" 2>&1 || true
			fi
		fi
		port=$((port + 1))
	done
done

echo "== Summary"
printf '   %s\n' "${summary[@]}"
exit "$failed"
