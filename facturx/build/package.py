#!/usr/bin/env python3
import os
import zipfile

MODULE = "facturx"
VERSION = "1.0.0"
ROOT = os.path.realpath(os.path.join(os.path.dirname(__file__), ".."))
PARENT = os.path.dirname(ROOT)
DIST = os.path.join(ROOT, "dist")
PACKAGE = os.path.join(DIST, f"module_{MODULE}-{VERSION}.zip")
SKIP_DIRS = {".git", "dist", "__pycache__"}

os.makedirs(DIST, exist_ok=True)

with zipfile.ZipFile(PACKAGE, "w", zipfile.ZIP_DEFLATED) as archive:
    for current, dirs, files in os.walk(ROOT):
        dirs[:] = [name for name in dirs if name not in SKIP_DIRS]
        for filename in files:
            path = os.path.join(current, filename)
            relative = os.path.relpath(path, PARENT)
            archive.write(path, relative)

print(PACKAGE)
