#!/usr/bin/env python3
"""The composer.lock of Fernway as a team that installed Partitura from Packagist has it.

    lock.py <composer.lock>     rewrites the Partitura entry (Composer wrote the path of this repository)
    lock.py --version           prints the version of this repository
"""
import json
import re
import sys
from pathlib import Path

REPO = Path(__file__).resolve().parents[3]
VERSION = re.search(r"const VERSION = '([^']+)'", (REPO / "src" / "PartituraBundle.php").read_text()).group(1)
if sys.argv[1] == "--version":
    print(VERSION)
    sys.exit()

path = Path(sys.argv[1])
lock = json.loads(path.read_text())
entry = next(p for p in lock["packages-dev"] if p["name"] == "andreapollastri/partitura")
url = "https://github.com/andreapollastri/partitura"
entry.pop("transport-options", None)
entry["version"] = f"v{VERSION}"
entry["source"] = {"type": "git", "url": f"{url}.git", "reference": f"v{VERSION}"}
entry["dist"] = {"type": "zip", "url": f"https://api.github.com/repos/andreapollastri/partitura/zipball/v{VERSION}", "reference": f"v{VERSION}", "shasum": ""}
entry["notification-url"] = "https://packagist.org/downloads/"
path.write_text(json.dumps(lock, indent=4, ensure_ascii=False) + "\n")
print(f"composer.lock: {len(lock['packages'])} packages, {len(lock['packages-dev'])} dev (partitura {VERSION})")
