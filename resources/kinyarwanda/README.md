# Kinyarwanda language resources

## Installed source: English–Kinyarwanda RBMT word list

The files in `pniyongabo-kinyarwandaRBMT/` were downloaded from the pinned
upstream commit
[`2166e9237c78db019b5621a5a3e374e13ca3d637`](https://github.com/pniyongabo/kinyarwandaRBMT/tree/2166e9237c78db019b5621a5a3e374e13ca3d637):

- `eng.txt` and `kinya.txt`: line-aligned English and Kinyarwanda entries
- `LICENSE.md`: upstream GNU GPL version 3 license

Both files contain 5,563 lines. One aligned pair is blank, leaving 5,562
candidate translations. The source also contains phrases and alternative forms;
it is not a curated modern dictionary or a grammar/conjugation resource. The
importer preserves the original forms and source, and inserts entries with
`review_status = 'pending'`. They are not shown to learners until a fluent
Kinyarwanda reviewer approves or corrects them in the language admin page.

The upstream repository's root license is GPL-3.0. Keep the included license
with the resource and comply with its terms when copying or distributing this
dataset. This attribution does not relicense the M-CARE application.

Import the paired files with:

```sh
php tools/import_kinyarwanda.php \
  --format=rbmt \
  --file=resources/kinyarwanda/pniyongabo-kinyarwandaRBMT \
  --source="Patrick Niyongabo English-Kinyarwanda RBMT word list" \
  --url=https://github.com/pniyongabo/kinyarwandaRBMT/tree/2166e9237c78db019b5621a5a3e374e13ca3d637 \
  --license=GPL-3.0 \
  --license-url=https://www.gnu.org/licenses/gpl-3.0.html \
  --version=2166e9237c78db019b5621a5a3e374e13ca3d637
```

The importer also accepts normalized CSV, TSV, JSON, and restricted SQL INSERT
files. Imported material is recorded in `tbl_kiny_import_sources`; use review
status and source attribution fields when importing other resources.

## Resources checked but not imported

The Kinyarwanda Wiktionary MediaWiki API and dump are available, but the
Kinyarwanda Wiktionary has no Kinyarwanda lemma category/list at the time of
research. It therefore did not provide a usable vocabulary or grammar dataset.
The installed RBMT word list is the only external lexical resource integrated
here. No external conjugation tables or grammar database were found and none
are fabricated by this module.
