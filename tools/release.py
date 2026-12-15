"""Check a release tag and write its release notes.

usage: python tools/release.py <tag> [--source DIR] [--notes-dir DIR] [--out FILE]

<tag> is the tag to release, such as v1.12.0. --source is a checkout of that tag (default: this checkout).
The tag must name the version in plugin.yml, and CHANGELOG.md must have a dated section for it
("## 1.12.0 · 2026-12-10"). The notes are <notes-dir>/<version>.md when that file exists
(default notes-dir: docs/releases in this checkout); otherwise the CHANGELOG section with a list of the
release files. The release workflow (.github/workflows/release.yml) runs this before it builds.
"""
from pathlib import Path
import argparse
import re
import sys

ROOT = Path(__file__).resolve().parents[1]
FILES = """### Files

| File | What it is |
| --- | --- |
| `Customies-Axolotl.phar` | The library. Put it in `plugins/` |
| `CustomiesShowcase.phar`, `CustomiesShowcase.mcpack`, `CustomiesShowcase-install.zip` | Optional example plugin, its resource pack, and both with an install guide |
| `SHA256SUMS.txt` | Checksums |
"""


def fail(message: str) -> None:
    print(f'release: {message}', file=sys.stderr)
    sys.exit(1)


def plugin_version(source: Path) -> str:
    match = re.search(r'^version:\s*["\']?([^"\'\s]+)', (source / 'plugin.yml').read_text(encoding='utf-8'), re.M)
    if not match:
        fail('plugin.yml has no version')
    return match[1]


def changelog_section(source: Path, version: str) -> tuple[str, str]:
    """Return the section's date and body (without its heading)."""
    text = (source / 'CHANGELOG.md').read_text(encoding='utf-8')
    heading = re.search(rf'^## {re.escape(version)} · (.+)$', text, re.M)
    if not heading:
        fail(f'CHANGELOG.md has no "## {version} · <date>" section')
    date = heading[1].strip()
    if not re.fullmatch(r'\d{4}-\d{2}-\d{2}', date):
        fail(f'the CHANGELOG.md section for {version} says "{date}"; give it the release date (YYYY-MM-DD) before tagging')
    following = re.search(r'^## ', text[heading.end():], re.M)
    body = text[heading.end():heading.end() + following.start()] if following else text[heading.end():]
    return date, body.strip() + '\n'


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('tag')
    parser.add_argument('--source', type=Path, default=ROOT)
    parser.add_argument('--notes-dir', type=Path, default=ROOT / 'docs/releases')
    parser.add_argument('--out', type=Path)
    args = parser.parse_args()

    match = re.fullmatch(r'v(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)', args.tag)
    if not match:
        fail(f'"{args.tag}" is not a release tag such as v1.12.0')
    version = match[1]
    found = plugin_version(args.source)
    if found != version:
        fail(f'the tag is {args.tag} but plugin.yml says version {found}')
    date, body = changelog_section(args.source, version)

    written = args.notes_dir / f'{version}.md'
    if written.is_file():
        notes = written.read_text(encoding='utf-8')
    else:
        notes = f'Released on {date}. These are the CHANGELOG.md notes for {version}.\n\n{body}\n{FILES}'
    if args.out:
        args.out.write_text(notes, encoding='utf-8')
    print(f'Customies {version} ({date}): notes from {written if written.is_file() else "CHANGELOG.md"}')


if __name__ == '__main__':
    main()
