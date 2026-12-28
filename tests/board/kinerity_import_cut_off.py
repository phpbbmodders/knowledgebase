#!/usr/bin/env python3
"""
Check imports from kinerity/knowledgebase that were cut off, and those an earlier build made.

Builds one disposable board with kinerity and seed-forum's fixtures for it,
then, on that board:
  1. an earlier build imports everything while it is being enabled; updating
     to this checkout must change no row and offer no import;
  2. the earlier build is killed in the middle of that import; enabling this
     checkout must finish it, and offer no import;
  3. this checkout's Import page is killed in the middle of page loads;
     opening it again must carry on and finish.
After each case kinerity_import_check.php compares every row with kinerity's
data, and this extension is purged and its working tables are dropped.

Inputs:  see --help. Needs seed-forum and phpbb-release-tools checkouts.
Output:  one line per check. Exit status: 0 when every check passed, 1 when
         any failed, 2 for bad arguments.
"""
import argparse
import html
import json
import os
import re
import shutil
import signal
import subprocess
import sys
import time
from pathlib import Path
from urllib.parse import urljoin

NEW = Path(__file__).resolve().parents[2]
REPOS = NEW.parent
# Not under ~/.cache: phpBB hides PHP warnings from files with "cache" in their path
WORK = Path.home() / ".local/share/phpbb-release-tools/kb-kinerity-import/cut-off"
STATE = "SELECT config_value FROM phpbb_config WHERE config_name = 'kb_kinerity_import'"
KB = "phpbbmodders/knowledgebase"
failures = 0


def ok(passed: object, label: str) -> None:
    """Print one check's result and count a failure."""
    global failures
    failures += not passed
    print(f"  [{'ok' if passed else 'FAIL'}] {label}", flush=True)


class Case:
    """One board and the commands that change it."""

    def __init__(self, args: argparse.Namespace) -> None:
        self.args = args
        self.name = f"{args.branch.replace('.', '')}-{args.database}"
        self.root = WORK / "boards" / self.name
        self.log = open(WORK / f"{self.name}.log", "w", encoding="utf-8")  # pylint: disable=consider-using-with
        self.board = None
        self.kinerity = args.kinerity.resolve()

    def config(self, label: str, extensions: dict) -> str:
        """Write a seed-forum config with these extensions ({name: source}); return its path."""
        path = WORK / f"{self.name}-{label}.yml"
        path.write_text(json.dumps({
            "board": {"root": str(self.root), "phpbb_branch": self.args.branch, "database": self.args.database,
                      "server_name": "localhost", "server_port": str(self.args.port),
                      "seeds": ["bin/seed-standard-fixtures.php"]},
            "styles": {},
            "extensions": {name: {"source": str(source), "seeds": []} for name, source in extensions.items()},
        }, indent=1), encoding="utf-8")
        return str(path)

    def seed_forum(self, config: str, *options: str) -> None:
        """Run seed-forum; stop when it fails."""
        subprocess.run([sys.executable, str(self.args.seed_forum / "bin/seed-forum.py"), "--config", config, *options],
                       stdout=self.log, stderr=subprocess.STDOUT, check=True)

    def php_command(self, *options: str) -> list:
        """The command that runs the board's PHP."""
        return [sys.executable, str(self.args.seed_forum / "bin/board-php.py"), str(self.root), *options]

    def php(self, *options: str) -> str:
        """Run the board's PHP; return its output."""
        run = subprocess.run(self.php_command(*options), capture_output=True, text=True, check=False)
        self.log.write(run.stdout + run.stderr)
        return run.stdout + run.stderr

    def kill(self, process: subprocess.Popen) -> None:
        """Kill PHP outright, also when it runs in seed-forum's container."""
        listed = subprocess.run(["docker", "ps", "--no-trunc", "--format", "{{.ID}} {{.Command}}"],
                                capture_output=True, text=True, check=False).stdout
        for line in listed.splitlines():
            if f"{self.root}/" in line and " php " in line:
                subprocess.run(["docker", "kill", line.split()[0]], capture_output=True, check=False)
        try:
            os.killpg(process.pid, signal.SIGKILL)
        except ProcessLookupError:
            pass
        process.wait()

    def build(self) -> None:
        """The board with kinerity filled and disabled."""
        if self.args.database == "mssql":
            # Its first migration inserts fixed ids, which MSSQL refuses
            source, self.kinerity = self.kinerity, WORK / f"{self.name}-kinerity-source"
            shutil.rmtree(self.kinerity, ignore_errors=True)
            shutil.copytree(source, self.kinerity)
            path = self.kinerity / "migrations/v10x/release_0_0_1.php"
            text = path.read_text(encoding="utf-8")
            start = text.index("$sample_data_article_category")
            path.write_text(re.sub(r"\n\t+'(?:category|article)_id'\t+=> 1,", "", text[:start]) + text[start:], encoding="utf-8")
        self.root.mkdir(parents=True, exist_ok=True)
        self.seed_forum(self.config("bare", {}), "--reset")
        helpers = self.root / "kb-board-checks"
        helpers.mkdir(exist_ok=True)
        for script in ("enable_kinerity.php", "kinerity_import_check.php", "table_snapshot.php"):
            shutil.copy(NEW / "tests/board" / script, helpers)
        only = self.config("kinerity", {"kinerity": self.kinerity})
        self.seed_forum(only, "--mount")
        self.php(str(helpers / "enable_kinerity.php"), str(self.root))
        self.seed_forum(only, "--purge-cache")
        self.php("-r", f"putenv('SEED_KINERITY_CATEGORIES={self.args.categories}'); putenv('SEED_KINERITY_ARTICLES={self.args.articles}'); "
                 f"$argv = $_SERVER['argv'] = ['seed', '{self.root}']; $argc = 2; "
                 f"require '{self.args.seed_forum}/bin/seed-kinerity-fixtures.php';")
        self.seed_forum(only, "--disable")

    def mount(self, checkout: Path) -> str:
        """Put this Knowledge Base checkout on the board; return the config."""
        config = self.config("both", {"kinerity": self.kinerity, "knowledgebase": checkout})
        self.seed_forum(config, "--remount")
        self.seed_forum(config, "--purge-cache")
        return config

    def count(self, table: str) -> int:
        """Rows in a table, 0 when it does not exist."""
        try:
            return int(self.board.sql(f"SELECT COUNT(*) FROM phpbb_{table}")[0][0])
        except (RuntimeError, IndexError, ValueError):
            return 0

    def rows(self) -> dict:
        """A fingerprint of every table of the extension."""
        out = self.php(str(self.root / "kb-board-checks/table_snapshot.php"), str(self.root))
        return json.loads(out[out.index("{"):])["tables"]

    def compare(self) -> None:
        """Every row against kinerity's data."""
        out = self.php(str(self.root / "kb-board-checks/kinerity_import_check.php"), str(self.root))
        ok("All checks passed" in out, "every row matches Kailey's data" + "".join(f"\n      {line}" for line in out.splitlines() if line.startswith("FAIL")))

    def clean(self, config: str) -> None:
        """Purge the Knowledge Base and drop the working copies, for the next case."""
        self.seed_forum(config, "--purge-cache")
        self.board.cli("extension:disable", KB)
        self.board.cli("extension:purge", KB)
        for table in ("articles", "categories", "article_category"):
            self.board.php(f"$phpbb_container->get('dbal.tools')->sql_table_drop('phpbb_kb_kinerity_{table}');", check=True)
        self.seed_forum(config, "--purge-cache")


def earlier_build(case: Case) -> None:
    """Cases 1 and 2: imports made or begun by an earlier build while enabling."""
    print(f"== {case.name}: imported by the earlier build")
    config = case.mount(case.args.earlier)
    case.board.cli("extension:enable", KB)
    before = case.rows()
    case.board.cli("extension:disable", KB)
    config = case.mount(NEW)
    out = case.board.cli("extension:enable", KB)
    ok("uccess" in out, "the update enables")
    ok(before["articles_table"]["rows"] >= case.args.articles and case.rows() == before, "the update changed no row")
    ok(not case.board.sql(STATE), "no import is offered")
    case.compare()
    case.clean(config)

    print(f"== {case.name}: the earlier build killed while importing")
    config = case.mount(case.args.earlier)
    process = subprocess.Popen(case.php_command(str(case.root / "bin/phpbbcli.php"), "extension:enable", KB),
                               stdout=case.log, stderr=subprocess.STDOUT, start_new_session=True)
    deadline = time.monotonic() + 300
    while process.poll() is None and not case.count("pmkb_articles") and time.monotonic() < deadline:
        time.sleep(0.1)
    case.kill(process)
    done = case.count("pmkb_articles")
    ok(0 < done < case.args.articles, f"it was killed part way ({done} articles)")
    config = case.mount(NEW)
    out = case.board.cli("extension:enable", KB)
    ok("uccess" in out, "this version enables")
    ok(not case.board.sql(STATE), "no import is offered")
    case.compare()
    case.clean(config)


def import_page(case: Case, requests) -> None:
    """Case 3: the Import page killed in the middle of page loads."""
    print(f"== {case.name}: the Import page killed while importing")
    case.mount(NEW)
    case.board.cli("extension:enable", KB)
    articles = case.count("kb_articles")
    environment = {**os.environ, "PHP_CLI_SERVER_WORKERS": "2"}
    admin, sid = requests.Session(), ""
    kills = 0
    for wait in (1.0, 2.5, 4.0, None):
        server = subprocess.Popen(case.php_command("-d", "opcache.enable=0", "-S", f"127.0.0.1:{case.args.port}", "-t", f"{case.root}/"),
                                  cwd=case.root, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=environment, start_new_session=True)
        try:
            for _ in range(300):
                try:
                    requests.head(f"{case.board.base}/images/index.htm", timeout=2)
                    break
                except requests.ConnectionError:
                    time.sleep(0.1)
            sid = sid or case.board.login(admin, acp=True)
            url = f"{case.board.base}/adm/index.php?i=-phpbbmodders-knowledgebase-acp-import_module&mode=import&sid={sid}"
            page = admin.get(url, timeout=60).text
            fields = {name: html.unescape(value) for name, value in
                      re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', page)}
            time.sleep(1.1)
            button = {"start": "Import now"} if "Import now" in page else {"continue": "Continue the import"}
            if "Continue the import" not in page and "Import now" not in page:
                break
            try:
                page = admin.post(url, data={**fields, **button}, timeout=wait or 600).text
            except requests.Timeout:
                kills += 1
                continue
            while refresh := re.search(r'http-equiv="refresh" content="\d+;\s*url=([^"]+)"', page, re.I):
                page = admin.get(urljoin(f"{case.board.base}/adm/", html.unescape(refresh.group(1))), timeout=600).text
            break
        finally:
            case.kill(server)
            print(f"  {case.count('pmkb_categories')} categories and {case.count('pmkb_articles')} articles so far")
    ok(kills > 0, f"{kills} page load(s) were killed")
    state = case.board.sql(STATE)
    ok(state and str(state[0][0]) == "3" and case.count("pmkb_articles") == articles, f"it finished with all {articles} articles")
    case.compare()


def main() -> int:
    """Parse the arguments, build the board and run the cases."""
    ap = argparse.ArgumentParser(description="Check kinerity/knowledgebase imports that were cut off or made by an earlier build.",
                                 epilog="Exit status: 0 all checks passed, 1 any failed, 2 bad arguments.")
    ap.add_argument("-k", "--kinerity", type=Path, required=True, help="kinerity/knowledgebase checkout")
    ap.add_argument("-e", "--earlier", type=Path, required=True,
                    help="checkout of an earlier Knowledge Base build that imports while it is being enabled")
    ap.add_argument("-b", "--branch", default="3.3", help="phpBB branch (default: 3.3)")
    ap.add_argument("-d", "--database", default="sqlite", help="database (default: sqlite)")
    ap.add_argument("-p", "--port", type=int, required=True, help="the board's port; nothing else may be serving on it")
    ap.add_argument("-c", "--categories", type=int, default=100, help="kinerity categories to seed (default: 100)")
    ap.add_argument("-a", "--articles", type=int, default=3000, help="kinerity articles to seed (default: 3000)")
    ap.add_argument("-r", "--release-tools", type=Path, default=REPOS / "phpbb-release-tools",
                    help="phpbb-release-tools checkout (default: beside this repository)")
    ap.add_argument("-s", "--seed-forum", type=Path, default=REPOS / "seed-forum",
                    help="seed-forum checkout (default: beside this repository)")
    args = ap.parse_args()
    args.earlier = args.earlier.resolve()
    if not (args.earlier / "inc/kinerity_import.php").is_file() or (args.earlier / "inc/kinerity_import_run.php").is_file():
        ap.error(f"{args.earlier} is not a build that imports while it is being enabled")
    sys.path.insert(0, str(args.release_tools / "phpbb-test-board"))
    from _venv import ensure_venv  # pylint: disable=import-error,import-outside-toplevel
    ensure_venv()
    import requests  # pylint: disable=import-outside-toplevel
    from _board import SeedBoard  # pylint: disable=import-error,import-outside-toplevel

    WORK.mkdir(parents=True, exist_ok=True)
    case = Case(args)
    try:
        case.build()
        case.board = SeedBoard(str(case.root), args.port, str(args.seed_forum))
        earlier_build(case)
        import_page(case, requests)
    finally:
        case.seed_forum(str(WORK / f"{case.name}-bare.yml"), "--unmount")
        both = WORK / f"{case.name}-both.yml"
        if both.is_file():
            case.seed_forum(str(both), "--unmount")
        if args.database != "sqlite":
            subprocess.run([sys.executable, str(args.seed_forum / "bin/db-container.py"), "stop", str(case.root)],
                           stdout=case.log, stderr=subprocess.STDOUT, check=False)
    print(f"  {failures} check(s) failed" if failures else "  all checks passed")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
