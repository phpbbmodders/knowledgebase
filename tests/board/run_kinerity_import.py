#!/usr/bin/env python3
"""
Run the import from kinerity/knowledgebase on a test board through the ACP's Import page.

Works the page the way an administrator does, and checks what it promises:
nothing is imported before it is started; requests without the page's token
are refused; the counts are right; an import left part way shows as paused,
locks the category pages and carries on, also with two requests at once; the
finished page says what is left to do; and hiding the page removes it.

Run it on a seed-forum board where kinerity was disabled and this extension
has just been enabled (tests/board/kinerity_import_upgrade.sh does). Compare
the result with kinerity's data afterwards with kinerity_import_check.php.

Inputs:  the board root, its port, and the phpbb-release-tools and seed-forum
         checkouts; --again after a purge, when the data comes from the
         kb_kinerity_* copies and kinerity's permissions may be gone.
Output:  one line per check, the number of page loads and the slowest one.
Exit status: 0 when every check passed, 1 when any failed, 2 for bad arguments.
"""
import argparse
import html
import re
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.parse import urljoin

REPOS = Path(__file__).resolve().parents[3]
REFRESH = re.compile(r'<meta http-equiv="refresh" content="\d+;\s*url=([^"]+)"', re.I)
MODULE = "i=-phpbbmodders-knowledgebase-acp-import_module&mode=import"
failures = 0


def ok(passed: object, label: str) -> None:
    """Print one check's result and count a failure."""
    global failures
    failures += not passed
    print(f"  [{'ok' if passed else 'FAIL'}] {label}", flush=True)


def text(page: str) -> str:
    """A page's text on one line, without tags."""
    return re.sub(r"\s+", " ", html.unescape(re.sub(r"<[^>]+>", " ", page)))


def hidden_fields(page: str) -> dict:
    """The hidden inputs of a page's forms."""
    fields = {}
    for tag in re.findall(r'<input[^>]*type="hidden"[^>]*>', page):
        name, value = re.search(r'name="([^"]+)"', tag), re.search(r'value="([^"]*)"', tag)
        if name:
            fields[name.group(1)] = html.unescape(value.group(1)) if value else ""
    return fields


def run(board, requests, again: bool) -> None:
    """Every check, in the order an administrator meets the page."""
    admin = requests.Session()
    sid = board.login(admin, acp=True)
    adm = f"{board.base}/adm/index.php"
    url = f"{adm}?{MODULE}&sid={sid}"
    timings = []

    def get(session, address: str):
        started = time.monotonic()
        response = session.get(address, timeout=600)
        timings.append(time.monotonic() - started)
        return response.text

    def post(data: dict, address: str = url) -> str:
        started = time.monotonic()
        response = admin.post(address, data=data, timeout=600)
        timings.append(time.monotonic() - started)
        return response.text

    def state() -> str:
        rows = board.sql("SELECT config_value FROM phpbb_config WHERE config_name = 'kb_kinerity_import'")
        return str(rows[0][0]) if rows else "none"

    def count(table: str) -> int:
        return int(board.sql(f"SELECT COUNT(*) FROM phpbb_{table}")[0][0])

    source = "kb_kinerity_" if again else "kb_"
    articles, categories = count(source + "articles"), count(source + "categories")
    copies = board.php("var_dump($phpbb_container->get('dbal.tools')->sql_table_exists('phpbb_kb_kinerity_articles'));", check=True)

    ok(state() == "1" and not count("pmkb_articles") and not count("pmkb_categories"),
       "enabling imported nothing and offers the import")
    ok(again or "false" in copies, "enabling copied nothing either")
    intro = board.sql("SELECT config_value FROM phpbb_config WHERE config_name = 'kb_intro_enabled'")
    ok(intro and str(intro[0][0]) == "0", "the introduction is off while the import waits")

    page = get(admin, url)
    plain = text(page)
    ok("acp-import_module" in get(admin, f"{adm}?i=-phpbbmodders-knowledgebase-acp-config_module&mode=settings&sid={sid}"),
       "the Knowledge Base menu lists the Import page")
    ok(f"Categories: {categories}" in plain and f"Articles: {articles}" in plain,
       f"the page counts {categories} categories and {articles} articles")

    member = requests.Session()
    board.login(member, "forum_alex", board.admin_password)
    index = f"{board.base}/{board.route('knowledgebase')}"
    if not again:
        ok("not authorised" in text(member.get(index, timeout=60).text), "members cannot see the empty knowledge base")

    ok("submitted form was invalid" in post({"start": "1"}) and state() == "1", "starting without the form token is refused")
    ok("submitted form was invalid" in get(admin, url + "&action=continue") and state() == "1",
       "a continue link without its hash is refused")

    fields = hidden_fields(page)
    time.sleep(1.1)
    timings.clear()
    page = post({**fields, "start": "Import now"})
    loads = 1
    refresh = REFRESH.search(page)
    if refresh:
        ok(state() == "2" and "Keep this page open" in text(page), "the first page load stops part way and reloads itself")
        paused = get(admin, url)
        ok("has been started but is not finished" in text(paused) and not REFRESH.search(paused),
           "coming back later shows the import as paused")
        manage = f"{adm}?i=-phpbbmodders-knowledgebase-acp-manage_module&mode=manage&sid={sid}&action=add&parent_id=0"
        form = hidden_fields(get(admin, manage))
        time.sleep(1.1)
        before = count("pmkb_categories")
        refused = text(post({**form, "category_name": "Too early", "update": "Submit"}, manage))
        ok("import from Kailey" in refused and "unfinished" in refused and count("pmkb_categories") >= before
           and not board.sql("SELECT category_id FROM phpbb_pmkb_categories WHERE category_name = 'Too early'"),
           "adding a category meanwhile is refused")

        # The page open in two tabs: both reload at the same moment
        address = urljoin(f"{board.base}/adm/", html.unescape(refresh.group(1)))
        with ThreadPoolExecutor(2) as pool:
            pages = list(pool.map(lambda _: get(admin, address), range(2)))
        loads += 2
        page = next((p for p in pages if not REFRESH.search(p)), pages[0])
        while refresh := REFRESH.search(page):
            page = get(admin, urljoin(f"{board.base}/adm/", html.unescape(refresh.group(1))))
            loads += 1
            if loads > 500:
                break
    else:
        print("  note: the import fitted in one page load, so pausing was not checked here")

    plain = text(page)
    finished = state() == "3" and "The import is finished" in plain
    ok(finished, "the import finishes")
    if not finished:
        print(f"      the board answered: {plain[-700:]}")
        return
    ok(f"Imported categories: {count('pmkb_categories') if again else categories}" in plain or f"Imported categories: {categories}" in plain,
       "the finished page counts the categories")
    ok(f"Imported articles: {articles}" in plain and count("pmkb_articles") == articles, f"all {articles} articles are there once")
    ok("search index" in plain and "Delete data" in plain, "it says what to do next")
    links = [html.unescape(link) for link in re.findall(r'<a href="([^"]+)"', page) if "manage_module" in link or "search_module" in link or "acp_extensions" in link]
    links = set(links) & {link for link in links if "action=" not in link}
    opened = [text(get(admin, urljoin(f"{board.base}/adm/", link))) for link in links]
    ok(len(links) >= 3 and not any("Module not accessible" in answer or "General Error" in answer for answer in opened),
       "its links to the categories, the search index and the extensions open")
    logged = [row[0] for row in board.sql("SELECT log_operation FROM phpbb_log WHERE log_operation LIKE 'LOG_KB_IMPORT%'")]
    ok(logged.count("LOG_KB_IMPORT_STARTED") == logged.count("LOG_KB_IMPORT_FINISHED") >= 1, "the admin log has the start and the finish")
    if not again:
        ok("not authorised" not in text(member.get(index, timeout=60).text), "members can see the knowledge base now")
    print(f"  {loads} page load(s), {sum(timings):.0f} s, the slowest {max(timings):.1f} s")

    page = post({**hidden_fields(page), "hide": "Hide this page"})
    ok("Are you sure" in text(page) and state() == "3", "hiding the page asks first")
    action = re.search(r'<form id="confirm"[^>]*action="([^"]+)"', page)
    page = post({**hidden_fields(page), "confirm": "Yes"}, urljoin(f"{board.base}/adm/", html.unescape(action.group(1))) if action else url)
    ok("has been removed from the menu" in text(page) and state() == "0", "and then removes it")
    ok("Import now" not in get(admin, url), "the page can no longer be opened")
    ok(count("pmkb_articles") == articles, "hiding it deleted nothing")
    errors = board.php_errors()
    ok(not errors, "no PHP errors" + (": " + "; ".join(errors)[:300] if errors else ""))


def main() -> int:
    """Parse the arguments, serve the board and run the checks."""
    ap = argparse.ArgumentParser(description="Import kinerity/knowledgebase data through the ACP's Import page and check it.",
                                 epilog="Exit status: 0 all checks passed, 1 any failed, 2 bad arguments.")
    ap.add_argument("root", help="the seed-forum board's root directory")
    ap.add_argument("-p", "--port", type=int, required=True, help="the board's port; nothing else may be serving on it")
    ap.add_argument("-a", "--again", action="store_true",
                    help="after a purge: expect the kb_kinerity_* copies as the source, without kinerity's permissions")
    ap.add_argument("-r", "--release-tools", default=str(REPOS / "phpbb-release-tools"),
                    help="phpbb-release-tools checkout (default: beside this repository)")
    ap.add_argument("-s", "--seed-forum", default=str(REPOS / "seed-forum"),
                    help="seed-forum checkout (default: beside this repository)")
    args = ap.parse_args()
    tools = Path(args.release_tools) / "phpbb-test-board"
    if not (tools / "_board.py").is_file():
        ap.error(f"{args.release_tools} is not a phpbb-release-tools checkout")

    sys.path.insert(0, str(tools))
    from _venv import ensure_venv  # pylint: disable=import-error,import-outside-toplevel
    ensure_venv()
    import requests  # pylint: disable=import-outside-toplevel
    from _board import SeedBoard  # pylint: disable=import-error,import-outside-toplevel

    board = SeedBoard(args.root, args.port, args.seed_forum)
    with board.serve():
        run(board, requests, args.again)
    print(f"  {failures} check(s) failed" if failures else "  import page: all checks passed")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
