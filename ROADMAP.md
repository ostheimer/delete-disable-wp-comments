# ROADMAP – Delete & Disable Comments

Stand: 2027-01-02 (v1.3.1 veröffentlicht)

## Erledigt

| Bereich | Status | Notizen |
|--------|--------|---------|
| Kernfunktionen (Spam löschen, alle löschen, Backup, Toggle) | ✅ | Admin unter **Werkzeuge → Kommentare löschen & deaktivieren** |
| `ddwpc_init()` ohne `wp_update_post()`-Schleife | ✅ | v1.0.2 – behebt Issue #1 (WPML/save_post) |
| Bulk-Close per SQL-UPDATE (hook-frei) | ✅ | Nur noch Wartungs-Button + Aktivierung |
| Toggle-AJAX ohne Bulk-UPDATE | ✅ | v1.0.3 – behebt „Updating…“-Hänger |
| `COUNT(*)` nur bei aktivem Toggle | ✅ | PR #3 |
| PHP-Smoke-Tests | ✅ | `tests/php/test-bug-fix.php`, `npm test` |
| Cypress E2E | ❌ entfernt | v1.0.3 – nur noch PHP-Tests |
| i18n DE/EN | ✅ | v1.0.5 – vollständige Übersetzungen `de_AT` + `de_DE` (52 Strings), `.pot` aktualisiert |
| EN/DE-Strategie dokumentiert | ✅ | `wordpress-org/README.md`, Kurzverweis in `README.md` |
| Plugin Check (PHPCS/WPCS) | ✅ | v1.0.4 – Tested up to 7.0, Sanitize, phpcs:ignore für Bulk-SQL |
| Reproduzierbares Release-ZIP (`npm run verify:release`) | ✅ | ZIP + SHA-256, Versionsabgleich und identischer Doppel-Build |
| GitHub Actions CI | ✅ | PHP-Lint, Regressionstests, ShellCheck und Release-Verifikation |
| GitHub Release Automation | ✅ | Tags `v*` veröffentlichen ZIP + SHA-256 erst nach grünen Tests |
| GitHub Release v1.0.6 | ✅ | Release-Artefakt aus dem getaggten, geprüften Commit |
| Deploy jobspot.at (SSH) | ✅ | 2026-05-21 – v1.0.3 → v1.0.4, `Tested up to: 7.0` |
| WordPress.org `readme.txt` überarbeitet | ✅ | Kurzbeschreibung, FAQ, Changelog 1.0.2/1.0.3, Tools-Menüpfad |
| WordPress.org Assets (Banner, Icon, Screenshots) | ✅ | `wordpress-org/assets/`, Generator: `scripts/generate-wordpress-org-assets.py` |
| SVN-/Asset-Doku | ✅ | `wordpress-org/README.md`, Review archiviert unter `documentation/archive/` |
| SVN-Zugangsdaten | ✅ | Am Mac in `.local/wordpress-org-svn.credentials` (gitignored, chmod 600), dazu in der Cloud-Umgebung hinterlegt |
| Löschfilter nach Status, Inhaltstyp und Datum | ✅ | v1.2.0 – PR #23 |
| Einmaliger Bewertungshinweis je Administrator | ✅ | v1.2.0 – PR #24, User-Meta `ddwpc_review_hint_shown` |
| Release 1.2.0 auf WordPress.org | ✅ | 26.12.2026, deutsche Texte in GlotPress eingetragen |
| CSV-Export unter PHP 7.2/7.3, Reaktionen auf Editor-Notizen bei deaktivierten Kommentaren | ✅ | v1.2.1 |
| Release 1.2.1 auf WordPress.org | ✅ | 27.12.2026, deutsche Texte in GlotPress eingetragen |
| Kommentare nur für ausgewählte Inhaltstypen abschalten | ✅ | v1.3.0, Option `ddwpc_disabled_post_types` (leer = gesamte Website) |
| Release 1.3.0 auf WordPress.org | ✅ | 27.12.2026, deutsche Texte in GlotPress eingetragen |
| Oberfläche in 22 weiteren Sprachen vollständig übersetzt, Laden vor WordPress 6.8 | ✅ | v1.3.1, maschinell übersetzt, nicht von Muttersprachlern geprüft |
| Release 1.3.1 auf WordPress.org | ✅ | 02.01.2027, erster SVN-Upload aus der Cloud |

## In Arbeit / Geplant

| Bereich | Priorität | Beschreibung |
|--------|-----------|--------------|
| Plugin Check bei künftigen WordPress-Versionen erneut prüfen | Mittel | Vor dem nächsten WordPress.org-Release lokal oder auf einer Testinstanz ausführen |
| GlotPress de_DE readme-Übersetzung | Mittel | Plugin-Beschreibung auf wordpress.org via translate.wordpress.org (Task 4 im Codex-Prompt) |
| PHPUnit / wp-env | Mittel | Smoke-Tests in offizielle WP-Testumgebung portieren |
| Playwright E2E (optional) | Niedrig | Ersetzt Cypress, falls wieder Browser-Tests gewünscht |
| `uninstall.php` | Niedrig | Optionen beim Deinstallieren aufräumen |
| Batch-Close für sehr große DBs | Niedrig | Chunked UPDATEs für Wartungs-Button bei Millionen Posts |
| DE-Screenshots für wordpress.org | Niedrig | Optional zusätzliche Screenshots mit deutscher UI |

## Bekannte Einschränkungen

- Kein Multisite-Support (bewusst out of scope).
- **Alle Kommentare jetzt schließen** kann auf sehr großen Installationen weiterhin dauern (ein SQL-`UPDATE`, aber ohne `save_post`-Hooks).
- Plugin-Deaktivierung löscht die Option `ddwpc_disable_comments` (Reaktivierung setzt Standard zurück).

## Testen

```bash
npm test
# oder
php tests/php/test-bug-fix.php
npm run verify:release   # reproduzierbares ZIP + SHA-256 nach dist/
```

> Die CI-/Release-Umstellung vom 2026-07-10 hat keine WordPress-Installation
> verändert und keinen Production-Deploy ausgelöst.
