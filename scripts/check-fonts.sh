#!/usr/bin/env bash
# T5-001 / T7-003: CI guard against HTML-as-font regressions.
#
# Background: 3 .ttf files in resources/fonts/ were saved HTML pages
# (~293 KB each). file_exists() in the renderers accepted them, base64
# embedded the HTML in @font-face, and wkhtmltopdf silently fell back
# to sans-serif (no Devanagari glyphs in rendered certificates / IDs).
#
# This script asserts that every font file in resources/fonts/ has a
# real TrueType/OpenType magic-byte signature.

set -euo pipefail

FONT_DIR="resources/fonts"

if [ ! -d "$FONT_DIR" ]; then
    echo "ERROR: font directory $FONT_DIR not found (run from project root)"
    exit 2
fi

failures=0
checked=0

shopt -s nullglob
for f in "$FONT_DIR"/*.ttf "$FONT_DIR"/*.otf; do
    checked=$((checked + 1))
    info=$(file -b "$f")
    if ! echo "$info" | grep -qE 'TrueType|OpenType'; then
        echo "ERROR: $f is not a real font"
        echo "       file(1) reports: $info"
        failures=$((failures + 1))
    fi
done
shopt -u nullglob

if [ $checked -eq 0 ]; then
    echo "WARNING: no .ttf/.otf files found in $FONT_DIR"
    exit 0
fi

if [ $failures -gt 0 ]; then
    echo ""
    echo "FAIL: $failures of $checked font file(s) are corrupt."
    exit 1
fi

echo "All $checked font(s) OK"
