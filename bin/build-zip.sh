#!/usr/bin/env bash
# Build build/atheer-smtp.zip from the committed files, leaving out
# everything marked export-ignore in .gitattributes.
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p build
rm -f build/atheer-smtp.zip
git archive --format=zip --prefix=atheer-smtp/ -o build/atheer-smtp.zip HEAD
echo "Built build/atheer-smtp.zip"
