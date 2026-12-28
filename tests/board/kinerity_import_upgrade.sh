#!/usr/bin/bash
#
# Knowledge Base extension for the phpBB Forum Software package
#
# @copyright (c) 2026, phpBB Modders, https://www.phpbbmodders.com/
# @license GNU General Public License, version 2 (GPL-2.0)
#
# Move boards from kinerity/knowledgebase to this checkout, the way an admin
# does, and check the import.
#
# For each phpBB branch and database: build a disposable board with
# seed-forum, enable kinerity (as the founder, tests/board/enable_kinerity.php)
# and fill it with seed-forum's kinerity fixtures. While kinerity is still
# enabled, enabling this checkout must be refused with the message that names
# Kailey's Knowledge Base and the /kb pages. Then disable kinerity and enable
# this checkout, and:
#   1. tests/board/run_kinerity_import.py imports the data on the ACP's
#      Import page, which must have waited for that;
#   2. tests/board/kinerity_import_check.php compares every row kinerity had
#      with what was imported, and checks kinerity was left installed;
#   3. kinerity is purged with phpBB's own Delete data, which must succeed
#      and leave this extension's tables alone;
#   4. phpbb-test-board's feature check runs on the board (adds a category
#      and an article, then disables, purges and enables this extension);
#   5. the import is then offered again, from the copies that were kept, and
#      works a second time.
#
# kinerity cannot be installed on MSSQL: its first migration inserts a fixed
# id into an identity column. On those boards a copy of it without the two
# sample ids is used, so the import itself is tested there too.
# PHP before 8.5.6 can stop on phpBB 4.0 with SQLite ("database is locked",
# php/php-src#21483); run this with another PHP first in PATH for that case.
# Boards are rebuilt from scratch on every run. Database containers are
# bound to 127.0.0.1 and removed afterwards.
#
# Exit status: 0 when every case passed, 1 when any failed, 2 for bad input.

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
NEW_CHECKOUT="$(cd "$SCRIPT_DIR/../.." && pwd)"
REPOS_DIR="$(cd "$NEW_CHECKOUT/.." && pwd)"
KINERITY_CHECKOUT=""
BRANCHES="3.3,master"
DATABASES="sqlite,mysql,mariadb,postgres,mssql"
# Not under ~/.cache: phpBB hides PHP warnings from files with "cache" in their path
WORK_DIR="$HOME/.local/share/phpbb-release-tools/kb-kinerity-import"
SEED_FORUM="$REPOS_DIR/seed-forum"
RELEASE_TOOLS="$REPOS_DIR/phpbb-release-tools"
BASE_PORT=8190
CATEGORIES=20
ARTICLES=300
FEATURE_CHECK=yes

usage() {
	cat <<'EOF'
Usage: bash kinerity_import_upgrade.sh -k KINERITY_CHECKOUT [options]

Move boards from kinerity/knowledgebase to this checkout and check the import.

Options:
  -k, --kinerity DIR      kinerity/knowledgebase checkout (required)
  -n, --new DIR           Knowledge Base checkout to move to (default: this checkout)
  -b, --branches LIST     phpBB branches, comma-separated (default: 3.3,master)
  -d, --databases LIST    databases, comma-separated (default: sqlite,mysql,mariadb,postgres,mssql)
  -c, --categories N      kinerity categories to seed (default: 20)
  -a, --articles N        kinerity articles to seed (default: 300)
  -q, --no-feature-check  leave out step 4, which opens every page of the article
                          list; for large imports, such as -c 200 -a 10000
  -w, --work-dir DIR      where boards, configs and logs go
                          (default: ~/.local/share/phpbb-release-tools/kb-kinerity-import)
  -s, --seed-forum DIR    seed-forum checkout (default: seed-forum beside this repository)
  -r, --release-tools DIR phpbb-release-tools checkout (default: beside this repository)
  -p, --base-port PORT    first board port; each board gets the next one (default: 8190)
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
		-k|--kinerity) KINERITY_CHECKOUT="${2:?}"; shift 2 ;;
		-n|--new) NEW_CHECKOUT="${2:?}"; shift 2 ;;
		-b|--branches) BRANCHES="${2:?}"; shift 2 ;;
		-d|--databases) DATABASES="${2:?}"; shift 2 ;;
		-c|--categories) CATEGORIES="${2:?}"; shift 2 ;;
		-a|--articles) ARTICLES="${2:?}"; shift 2 ;;
		-q|--no-feature-check) FEATURE_CHECK=no; shift ;;
		-w|--work-dir) WORK_DIR="${2:?}"; shift 2 ;;
		-s|--seed-forum) SEED_FORUM="${2:?}"; shift 2 ;;
		-r|--release-tools) RELEASE_TOOLS="${2:?}"; shift 2 ;;
		-p|--base-port) BASE_PORT="${2:?}"; shift 2 ;;
		-h|--help) usage; exit 0 ;;
		*) die "unknown argument $1 (see --help)" ;;
	esac
done

[ -n "$KINERITY_CHECKOUT" ] || die "--kinerity is required"
KINERITY_CHECKOUT="$(cd "$KINERITY_CHECKOUT" && pwd)" || die "no such directory: $KINERITY_CHECKOUT"
NEW_CHECKOUT="$(cd "$NEW_CHECKOUT" && pwd)" || die "no such directory: $NEW_CHECKOUT"
grep -q '"kinerity/knowledgebase"' "$KINERITY_CHECKOUT/composer.json" 2>/dev/null || die "$KINERITY_CHECKOUT is not a kinerity/knowledgebase checkout"
[ -f "$NEW_CHECKOUT/config/tables.yml" ] || die "$NEW_CHECKOUT is not a Knowledge Base checkout"
[ -f "$SEED_FORUM/bin/seed-kinerity-fixtures.php" ] || die "$SEED_FORUM is not a seed-forum checkout with the kinerity fixtures"
[ -f "$RELEASE_TOOLS/phpbb-test-board/feature_checks.py" ] || die "$RELEASE_TOOLS is not a phpbb-release-tools checkout"
for number in "$BASE_PORT" "$CATEGORIES" "$ARTICLES"; do
	[[ "$number" =~ ^[0-9]+$ ]] || die "--base-port, --categories and --articles take numbers"
done

mkdir -p "$WORK_DIR"
IFS=, read -r -a branch_list <<< "$BRANCHES"
IFS=, read -r -a database_list <<< "$DATABASES"

# One seed-forum config: the board with the given extensions ("label=source=seed" each).
write_config() {
	local file="$1" root="$2" branch="$3" database="$4" port="$5"
	shift 5
	{
		echo "# Written by knowledgebase tests/board/kinerity_import_upgrade.sh; rewritten on every run."
		echo "board:"
		echo "  root: '$root'"
		echo "  phpbb_branch: '$branch'"
		echo "  database: $database"
		echo "  server_name: localhost"
		echo "  server_port: '$port'"
		echo "  seeds:"
		echo "    - bin/seed-standard-fixtures.php"
		echo "styles: {}"
		if [ $# -eq 0 ]; then
			echo "extensions: {}"
		else
			echo "extensions:"
		fi
		local entry label source seed
		for entry in "$@"; do
			IFS='=' read -r label source seed <<< "$entry"
			echo "  $label:"
			echo "    source: '$source'"
			if [ -n "$seed" ]; then
				echo "    seeds:"
				echo "      - $seed"
			else
				echo "    seeds: []"
			fi
		done
	} > "$file"
}

seed_forum() {
	python3 "$SEED_FORUM/bin/seed-forum.py" "$@"
}

board_php() {
	python3 "$SEED_FORUM/bin/board-php.py" "$@"
}

# kinerity's fixtures on the board $root. A container for MSSQL boards does not
# get this script's environment, so there the sizes are set inside PHP.
seed_kinerity() {
	if [ "$database" = mssql ]; then
		board_php "$root" -r "putenv('SEED_KINERITY_CATEGORIES=$CATEGORIES'); putenv('SEED_KINERITY_ARTICLES=$ARTICLES');
			\$argv = \$_SERVER['argv'] = ['seed', '$root']; \$argc = 2; require '$SEED_FORUM/bin/seed-kinerity-fixtures.php';"
	else
		seed_forum --config "$kinerity_config" --only kinerity --seed-only
	fi
}

import_page() {
	python3 "$NEW_CHECKOUT/tests/board/run_kinerity_import.py" "$root" --port "$port" \
		--release-tools "$RELEASE_TOOLS" --seed-forum "$SEED_FORUM" "$@" 2>&1 | tee -a "$log"
}

summary=()
failed=0
port="$BASE_PORT"
export SEED_KINERITY_CATEGORIES="$CATEGORIES" SEED_KINERITY_ARTICLES="$ARTICLES"
for branch in "${branch_list[@]}"; do
	for database in "${database_list[@]}"; do
		name="${branch//./}-$database"
		root="$WORK_DIR/boards/$name"
		bare_config="$WORK_DIR/$name-bare.yml"
		kinerity_config="$WORK_DIR/$name-kinerity.yml"
		both_config="$WORK_DIR/$name-switch.yml"
		log="$WORK_DIR/$name.log"
		if ss -ltn | grep -q ":$port "; then
			echo "== $name: port $port is in use; skipping" >&2
			summary+=("$name: SKIPPED (port $port in use)")
			failed=1
			port=$((port + 1))
			continue
		fi
		kinerity_source="$KINERITY_CHECKOUT"
		if [ "$database" = mssql ]; then
			kinerity_source="$WORK_DIR/$name-kinerity-source"
			rm -rf "$kinerity_source"
			cp -r "$KINERITY_CHECKOUT" "$kinerity_source"
			sed -i -E "/^\t\t\t\t'(category|article)_id'\t+=> 1,\$/d" "$kinerity_source/migrations/v10x/release_0_0_1.php"
			# The link between the two sample rows has no identity column
			sed -i -E "/sample_data_article_category = array\(/,/^\t\t\);/s/^\t\t\tarray\(\$/&\n\t\t\t\t'category_id' => 1,\n\t\t\t\t'article_id' => 1,/" "$kinerity_source/migrations/v10x/release_0_0_1.php"
		fi
		mkdir -p "$root"
		write_config "$bare_config" "$root" "$branch" "$database" "$port"
		write_config "$kinerity_config" "$root" "$branch" "$database" "$port" "kinerity=$kinerity_source=bin/seed-kinerity-fixtures.php"
		write_config "$both_config" "$root" "$branch" "$database" "$port" "kinerity=$kinerity_source=" "knowledgebase=$NEW_CHECKOUT="
		: > "$log"
		# On MSSQL boards seed-forum runs PHP in a container that sees only the
		# board's folder, so the board scripts go there. They are copied after
		# --reset, which refuses a folder that holds anything but phpBB.
		helpers="$root/kb-board-checks"
		copy_helpers() {
			mkdir -p "$helpers" \
				&& cp "$NEW_CHECKOUT/tests/board/enable_kinerity.php" "$NEW_CHECKOUT/tests/board/kinerity_import_check.php" \
					"$NEW_CHECKOUT/tests/board/table_snapshot.php" "$helpers/"
		}
		result="passed"
		echo "== $name: board with kinerity, $CATEGORIES categories and $ARTICLES articles (log: $log)"
		if ! seed_forum --config "$bare_config" --reset >> "$log" 2>&1 \
				|| ! copy_helpers >> "$log" 2>&1 \
				|| ! seed_forum --config "$kinerity_config" --mount >> "$log" 2>&1 \
				|| ! board_php "$root" "$helpers/enable_kinerity.php" "$root" >> "$log" 2>&1 \
				|| ! seed_forum --config "$kinerity_config" --purge-cache >> "$log" 2>&1 \
				|| ! seed_kinerity >> "$log" 2>&1; then
			tail -15 "$log" | sed 's/^/   /'
			result="KINERITY BOARD FAILED"
		else
			echo "== $name: enabling the Knowledge Base while kinerity is enabled must be refused"
			refused=""
			if seed_forum --config "$both_config" --remount >> "$log" 2>&1; then
				refused="$(board_php "$root" "$root/bin/phpbbcli.php" extension:enable phpbbmodders/knowledgebase 2>&1)" && refused="ENABLED: $refused"
				echo "$refused" >> "$log"
			fi
			# phpBB's CLI wraps the message across lines; compare it on one line
			refused="$(tr -s '[:space:]' ' ' <<< "$refused")"
			if grep -q "^ENABLED" <<< "$refused" \
					|| ! grep -qF "Kailey's Knowledge Base (kinerity/knowledgebase) is still enabled" <<< "$refused" \
					|| ! grep -qF "same /kb pages" <<< "$refused"; then
				echo "   FAIL: not refused with the expected message: $(cut -c1-300 <<< "$refused")"
				result="REFUSAL MESSAGE FAILED"
			else
				echo "   ok: refused with the message naming Kailey's Knowledge Base and the /kb pages"
			fi
			echo "== $name: disable kinerity, enable the Knowledge Base"
			start=$SECONDS
			if ! seed_forum --config "$kinerity_config" --disable >> "$log" 2>&1 \
					|| ! seed_forum --config "$both_config" --remount >> "$log" 2>&1 \
					|| ! seed_forum --config "$both_config" --only knowledgebase --enable >> "$log" 2>&1; then
				tail -15 "$log" | sed 's/^/   /'
				result="ENABLE FAILED"
			else
				echo "   enabled in $((SECONDS - start)) s"
				echo "== $name: import on the ACP's Import page"
				import_page || result="IMPORT PAGE FAILED"
				echo "== $name: import check"
				if ! board_php "$root" "$helpers/kinerity_import_check.php" "$root" 2>&1 | tee -a "$log" | grep -E "^FAIL|checks? (passed|failed)"; then
					result="IMPORT CHECK FAILED"
				elif grep -q "^FAIL" "$log"; then
					result="IMPORT CHECK FAILED"
				fi
				echo "== $name: purge kinerity with its own Delete data"
				purge="$(board_php "$root" "$root/bin/phpbbcli.php" extension:purge kinerity/knowledgebase --no-interaction 2>&1)" || true
				echo "$purge" >> "$log"
				tables="$(board_php "$root" "$helpers/table_snapshot.php" "$root" 2>> "$log" || true)"
				if ! grep -qi "success" <<< "$purge"; then
					echo "   FAIL kinerity's purge: $(tail -2 <<< "$purge" | tr '\n' ' ')"
					result="KINERITY PURGE FAILED"
				elif ! jq -e '(.old_tables | length == 0) and ([.tables[] | select(.table | test("_pmkb_")) | .rows] | length == 17)' <<< "$tables" > /dev/null; then
					echo "   FAIL after kinerity's purge: $(jq -c '{old_tables}' <<< "$tables" 2>/dev/null || echo 'no table list')"
					result="KINERITY PURGE FAILED"
				else
					echo "   ok: kinerity purged, its kb_* tables gone, every pmkb_* table still there ($(jq '.tables.articles_table.rows' <<< "$tables") articles)"
				fi
				seed_forum --config "$both_config" --purge-cache >> "$log" 2>&1 || true
				echo "== $name: feature check"
				if [ "$FEATURE_CHECK" = no ]; then
					echo "   left out; disabling, purging and enabling this extension"
					for step in disable purge enable; do
						board_php "$root" "$root/bin/phpbbcli.php" "extension:$step" phpbbmodders/knowledgebase --no-interaction >> "$log" 2>&1 \
							|| result="ROUND TRIP FAILED"
					done
				elif ! "$RELEASE_TOOLS/phpbb-test-board/feature_checks.py" "$NEW_CHECKOUT" --seed-board "$root" --port "$port" \
						--seed-forum "$SEED_FORUM" 2>&1 | tee -a "$log"; then
					result="FEATURE CHECK FAILED"
				fi
				echo "== $name: import again after the purge"
				import_page --again || result="SECOND IMPORT FAILED"
			fi
		fi
		[ "$result" = passed ] || failed=1
		summary+=("$name: $result")
		rm -rf "$helpers"
		seed_forum --config "$both_config" --unmount >> "$log" 2>&1 \
			|| echo "   Warning: could not unmount the extensions from $root; see $log" >&2
		if [ "$database" != sqlite ]; then
			python3 "$SEED_FORUM/bin/db-container.py" stop "$root" >> "$log" 2>&1 || true
		fi
		port=$((port + 1))
	done
done

echo "== Summary"
printf '   %s\n' "${summary[@]}"
exit "$failed"
