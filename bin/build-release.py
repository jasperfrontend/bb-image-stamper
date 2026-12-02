#!/usr/bin/env python3
"""Build a release of the BB Image Stamper plugin.

Produces two files in --out (default: dist/):

  bb-image-stamper-plugin.zip   installable plugin; its top folder is the
                                plugin folder name, so WordPress updates the
                                installed copy in place
  bb-image-stamper.json         update manifest read by BBIS_Updater

Fails (exit 1) when the versions in the plugin disagree with each other or
with the release tag, or when the repository constant and the Update URI
header disagree. Uses only the Python standard library.

  python bin/build-release.py --tag v0.1.0 --notes-file notes.md
"""

import argparse
import datetime
import json
import os
import re
import sys
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PLUGIN_DIR = os.path.join(ROOT, "wordpress", "wp-content", "plugins", "bb-image-stamper-plugin")
PLUGIN_SLUG = os.path.basename(PLUGIN_DIR)
MAIN_FILE = os.path.join(PLUGIN_DIR, "bb-image-stamper.php")
ZIP_NAME = PLUGIN_SLUG + ".zip"
MANIFEST_NAME = "bb-image-stamper.json"

# Paths (relative to the plugin folder) that are not shipped.
EXCLUDE_DIRS = {"tests", "node_modules", ".git", ".idea"}
EXCLUDE_FILES = {".DS_Store", "Thumbs.db"}


def fail(message):
    print("error: " + message, file=sys.stderr)
    sys.exit(1)


def read_main_file():
    with open(MAIN_FILE, encoding="utf-8") as fh:
        source = fh.read()

    def header(name):
        match = re.search(r"^\s*\*\s*" + re.escape(name) + r":\s*(.+?)\s*$", source, re.M)
        return match.group(1) if match else ""

    def constant(name):
        match = re.search(r"define\(\s*'" + re.escape(name) + r"'\s*,\s*'([^']+)'\s*\)", source)
        return match.group(1) if match else ""

    return {
        "version": header("Version"),
        "requires": header("Requires at least"),
        "requires_php": header("Requires PHP"),
        "tested": header("Tested up to"),
        "update_uri": header("Update URI"),
        "const_version": constant("BBIS_VERSION"),
        "repo": constant("BBIS_GITHUB_REPO"),
    }


def check(info, tag):
    if not re.match(r"^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$", info["version"]):
        fail("Version header '%s' is not a semantic version (x.y.z)" % info["version"])
    if info["const_version"] != info["version"]:
        fail("BBIS_VERSION is '%s' but the Version header is '%s'" % (info["const_version"], info["version"]))
    if tag is not None and tag != "v" + info["version"]:
        fail("tag '%s' does not match the plugin version 'v%s'" % (tag, info["version"]))
    if not info["repo"]:
        fail("BBIS_GITHUB_REPO is not defined")
    if info["update_uri"].rstrip("/") != "https://github.com/" + info["repo"]:
        fail("Update URI '%s' does not point at BBIS_GITHUB_REPO '%s'" % (info["update_uri"], info["repo"]))


def build_zip(path):
    count = 0
    with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED) as zf:
        for dirpath, dirnames, filenames in os.walk(PLUGIN_DIR):
            dirnames[:] = sorted(d for d in dirnames if d not in EXCLUDE_DIRS)
            for name in sorted(filenames):
                if name in EXCLUDE_FILES:
                    continue
                full = os.path.join(dirpath, name)
                rel = os.path.relpath(full, PLUGIN_DIR).replace(os.sep, "/")
                zf.write(full, PLUGIN_SLUG + "/" + rel)
                count += 1
    return count


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--tag", help="release tag, e.g. v0.1.0 (checked against the plugin version)")
    parser.add_argument("--notes-file", help="Markdown release notes to embed in the manifest")
    parser.add_argument("--out", default=os.path.join(ROOT, "dist"), help="output folder (default: dist/)")
    args = parser.parse_args()

    info = read_main_file()
    check(info, args.tag)

    notes = ""
    if args.notes_file:
        with open(args.notes_file, encoding="utf-8") as fh:
            notes = fh.read().strip()

    os.makedirs(args.out, exist_ok=True)
    zip_path = os.path.join(args.out, ZIP_NAME)
    files = build_zip(zip_path)

    tag = args.tag or "v" + info["version"]
    manifest = {
        "version": info["version"],
        "package": "https://github.com/%s/releases/download/%s/%s" % (info["repo"], tag, ZIP_NAME),
        "requires": info["requires"],
        "requires_php": info["requires_php"],
        "tested": info["tested"],
        "released": datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%d %H:%M:%S"),
        "notes": notes,
    }
    manifest_path = os.path.join(args.out, MANIFEST_NAME)
    with open(manifest_path, "w", encoding="utf-8", newline="\n") as fh:
        json.dump(manifest, fh, indent=2, ensure_ascii=False)
        fh.write("\n")

    print("Built %s (%d files) and %s for %s" % (ZIP_NAME, files, MANIFEST_NAME, tag))


if __name__ == "__main__":
    main()
