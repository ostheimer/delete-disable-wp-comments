# Delete & Disable Comments

WordPress-Plugin (Slug `delete-disable-comments`, Funktionspräfix `ddwpc_`): zeigt Kommentarzahlen,
löscht ausgewählte Kommentartypen in fortsetzbaren Schritten, exportiert CSV und deaktiviert
öffentliche Kommentare, ohne Editor-Notizen zu verlieren. Veröffentlicht auf
https://wordpress.org/plugins/delete-disable-comments/ (Autor-Konto `helpstring`).

## Programm für dieses Projekt

PM ist der Koordinator des Cloud-Projekts „Delete & Disable Comments“ in **Claude Code**. Er reiht und
vergibt die Aufgaben, lässt sie prüfen, mergt Pull Requests, veröffentlicht Versionen und stellt dem Inhaber
die Fragen, immer nur eine auf einmal. Der frühere PM-Chat am Mac ist abgelöst. (Entscheidung des Inhabers,
27.12.2026)

- Ein Issue bearbeitet immer nur ein Programm: ohne Label Claude Code, mit `bearbeitung:codex` Codex.
  Überschneidungen mit anderen Projekten werden über ein GitHub-Issue abgestimmt.
- Umsetzung und Review laufen in getrennten Threads. Urteil und Belege stehen vor dem Merge im Pull Request.
- Vor jeder sichtbaren Änderung bekommt der Inhaber ein Bild vom Ist-Zustand und vom Entwurf und sagt Ja.
- Ohne das Ja des Inhabers zu genau dieser Version weder Tag `v*` noch SVN-Upload. Liegt es vor, wird nicht noch
  einmal gefragt. Einen vorhandenen Tag nie neu setzen.
- Den Tag `v*` setzt ein Chat am Mac, den der Koordinator startet, weil das aus der Cloud nicht geht. Beobachtung,
  keine Vorgabe des Inhabers: Bei 1.3.1 nahm die Sicherheitsprüfung am Mac eine weitergegebene Kartenantwort nicht
  an, sondern erst seine getippte Nachricht. Damit er nur einmal gefragt wird, bittet die Frage nach der Freigabe
  gleich um einen getippten Satz, der Version und Tag nennt. Der SVN-Upload nach wordpress.org läuft aus der Cloud
  (erstmals am 02.01.2027 mit 1.3.1) oder am Mac. Die Datei mit den SVN-Zugangsdaten nie anzeigen. Ist der Mac für
  den Tag nicht erreichbar, wartet die Veröffentlichung, und der Koordinator sagt es dem Inhaber.
- Ist eine Version mit wesentlicher Neuerung live geprüft, bekommt ihr GitHub-Release zusätzlich zum
  vorhandenen Text den Abschnitt „Projekt-Update“ nach dem Muster von v1.2.0. Kein neuer Tag, und nie für
  Sicherheitslücken oder interne Änderungen.
- Das Repo ist öffentlich: nichts zu Kunden, Zugängen oder Privatem in Issues, Pull Requests und Commits.

## Aufbau

- Der Plugin-Quellcode liegt in `wp-content/plugins/delete-disable-comments/` (Haupt-Datei,
  `admin/`, `includes/`, `languages/`, `readme.txt`). Nur dieser Ordner kommt ins Release-ZIP
  (`scripts/build-release.sh` packt `git ls-files` dieses Ordners).
- `wp-content/plugins/classic-editor/` und `wp-content/plugins/plugin-check/` sind mitversionierte
  Fremd-Plugins (rund 2.200 Dateien, mit eigener Lizenz) und nicht Teil des Release-ZIP.
- `wordpress-org/` enthält Banner, Icon, Screenshots (SVN-Ordner `/assets`), die deutsche
  `readme-de_DE.txt` und die SVN-Anleitung (`wordpress-org/README.md`).
- UI-Quellstrings sind englisch, mitgeliefert werden kompilierte `.mo`-Dateien (u. a. `de_AT`,
  `de_DE`). Die Projektdoku ist deutsch. `docker-compose.yml` steht in der `.gitignore`.

## Befehle

- `npm test` führt die Skripte in `tests/php/` aus (eigenständige PHP-Skripte, keine
  WordPress-Installation).
- `npm run verify:release` prüft, dass Version in `package.json`, Plugin-Header und
  `Stable tag` in `readme.txt` übereinstimmen, baut `dist/delete-disable-comments.zip` zweimal
  und verlangt identische SHA-256-Summen. Die Konstante `DDWPC_VERSION` wird nicht geprüft und muss
  von Hand mitgezogen werden.

## CI und Release

- `ci.yml` ist auf GitHub von Hand abgeschaltet und bleibt es (Entscheidung des Inhabers, 24.11.2026). Ihre
  Prüfungen laufen deshalb vor jedem Merge von Hand und stehen im Pull Request: PHP-Lint, `npm test`,
  ShellCheck, `verify:release` und WordPress Plugin Check (Befehle wie in `ci.yml`).
- `release.yml` startet nur bei einem Tag `v*` (nicht bei Push auf `main`): Tests, Verifikation
  gegen die Tag-Version, dann `gh release create` mit ZIP und SHA-256-Datei. Ein Merge auf
  `main` veröffentlicht nichts.
- Nach wordpress.org gelangt nichts automatisch. Dort wird von Hand per SVN veröffentlicht
  (Ablauf: `wordpress-org/README.md`: `trunk/` synchronisieren und committen, dann `tags/<version>`;
  `Stable tag` in `trunk/readme.txt` muss zum Tag passen). Die SVN-Zugangsdaten liegen am Mac in
  `.local/wordpress-org-svn.credentials` (gitignored) und als Netzwerk-Geheimnis in der Cloud-Umgebung, nie im Repo.

## Fallen

- Löschen ist endgültig. Der CSV-Export enthält keine Kommentar-Metadaten und ist kein
  wiederherstellbares Backup; vor einer Löschung braucht es ein Datenbank-Backup über den Hoster.
- Standardmäßig bleiben Editor-Notizen, Produktbewertungen und benutzerdefinierte Kommentartypen
  von der Löschung ausgenommen.
- Das Schließen bestehender Beiträge läuft als ein hook-freies SQL-`UPDATE` (nur über „Alle
  Kommentare jetzt schließen“ oder bei Aktivierung), nie bei jedem Request. Ein `wp_update_post()`
  aus `init` hat zuvor Fatal Errors mit WPML, Yoast und Polylang verursacht (Issue 1).
- Kein Multisite-Support (bewusst).

## Weiterführend

- `ROADMAP.md` (Stand und offene Punkte), `README.md` (Changelog, Build, Verzeichnis),
  `documentation/archive/wordpress-org-review-feedback.md` (Review-Feedback von wordpress.org).
