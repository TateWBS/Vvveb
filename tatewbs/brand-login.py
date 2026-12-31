#!/usr/bin/env python3
"""Apply TateWBS login branding in an extracted/build staging directory only."""
import argparse
from pathlib import Path
import re

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("staging_root", type=Path)
args = parser.parse_args()
root = args.staging_root.resolve()
if (root / "config/db.php").exists() or (root / ".git").exists():
    raise SystemExit("Use a clean staging directory, not a live install or git checkout.")
path = root / "public/admin/default/user/login.html"
source = path.read_text(encoding="utf-8")
if "<title>TateWBS Admin Page</title>" in source:
    raise SystemExit("Already branded; use a clean staging directory.")
source, count = re.subn(r"<title>Vvveb - Login</title>", "<title>TateWBS Admin Page</title>", source)
if count != 1:
    raise SystemExit("Unexpected login title; review upstream template.")
pattern = r'(<div class="logo-content">)\s*<a href="//www\.vvveb\.com"[^>]*>\s*<img src="img/logom\.png"[^>]*>\s*<span class="visually-hidden">Powered by Vvveb</span>\s*</a>\s*(</div>)'
replacement = r'\1\n        <h1 class="h3 fw-semibold mb-2" style="font-size:clamp(1.25rem,4vw,1.75rem);color:var(--bs-body-color,inherit)">TateWBS Admin Page</h1>\n        <p class="text-body-secondary small mb-2">Sign in to manage your website.</p>\n        <a href="https://go.tatewbs.link/tatewbs" class="small text-body-secondary" target="_blank" rel="noopener noreferrer">TateWBS</a> · <a href="https://www.vvveb.com" class="small text-body-secondary">Built on Vvveb</a>\n      \2'
source, count = re.subn(pattern, replacement, source)
if count != 1 or 'data-v-csrf' not in source or 'name="safemode"' not in source:
    raise SystemExit("Unexpected login markup; no changes written.")
path.write_text(source, encoding="utf-8")
print("TateWBS login branding applied.")
