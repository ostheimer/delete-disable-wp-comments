# WordPress.org – Plugin-Verzeichnis

Assets und Anleitung für das [Plugin-Verzeichnis auf WordPress.org](https://wordpress.org/plugins/delete-disable-comments/).

## Ordnerstruktur

```
wordpress-org/
├── README.md          # Diese Datei
└── assets/            # Banner, Icon, Screenshots (SVN /assets, nicht im Plugin-Tag)
    ├── banner-772x250.png
    ├── banner-1544x500.png
    ├── icon-128x128.png
    ├── icon-256x256.png
    ├── screenshot-1.png … screenshot-5.png
    └── blueprints/
        └── blueprint.json   # Live Preview (WordPress Playground)
```

Der Plugin-Quellcode für SVN liegt in `wp-content/plugins/delete-disable-comments/` (inkl. `readme.txt`).

## Assets neu generieren

```bash
python3 -m venv .venv-assets
.venv-assets/bin/pip install Pillow
.venv-assets/bin/python scripts/generate-wordpress-org-assets.py
```


## SVN-Zugangsdaten

Am Mac liegen SVN-Benutzername und -Passwort in `.local/wordpress-org-svn.credentials` (Datei ist via `.gitignore` ausgeschlossen, Berechtigung `600`). In der Cloud-Umgebung sind sie als Netzwerk-Geheimnis für `plugins.svn.wordpress.org` hinterlegt, die Umgebung ergänzt sie selbst. Passwörter gehören nicht ins Git-Repository und werden nie angezeigt. Wer das SVN-Passwort neu erzeugt, muss es an beiden Stellen ersetzen.

**Anmeldung prüfen, ohne etwas zu veröffentlichen:** Einen Ordner anlegen, den es schon gibt. Lesen allein prüft das Passwort nicht.

```bash
svn mkdir https://plugins.svn.wordpress.org/delete-disable-comments/trunk -m "auth check" --non-interactive --no-auth-cache
# „Path already exists“: Anmeldung gültig. „Authentication failed“: Zugangsdaten fehlen oder sind falsch.
```

- Am Mac zusätzlich `--username helpstring --password-from-stdin` und Zeile 2 der Datei per Pipe übergeben.
- In der Cloud `subversion` installieren und SVN mit `--config-option servers:global:http-proxy-host=…`, `http-proxy-port=…` und `ssl-authority-files=…` auf den Proxy der Umgebung einstellen (SVN liest `HTTPS_PROXY` nicht).

## SVN-Upload (Plugin-Autor)

1. **Checkout** (einmalig, wenn noch nicht vorhanden):

   ```bash
   svn co https://plugins.svn.wordpress.org/delete-disable-comments/
   cd delete-disable-comments
   ```

2. **Plugin-Release (Tag)** – z. B. Version 1.1.0: zuerst den geprüften Quellcode nach `trunk/` synchronisieren und committen, dann exakt diesen Stand taggen.

   ```bash
   # Dateien aus dem Repo in trunk/ synchronisieren (rsync oder manuell)
   svn add --force trunk/*
   svn commit -m "Release 1.1.0 trunk"
   svn cp trunk tags/1.1.0
   svn commit -m "Tag 1.1.0"
   ```

3. **Assets** (Banner, Icon, Screenshots) – Ordner `/assets` auf SVN-Root-Ebene, **nicht** im Plugin-Ordner:

   ```bash
   cp -R ../wordpress-org/assets/. assets/
   svn add --force assets
   svn commit -m "Update plugin directory assets"
   ```

4. **Stable Tag** in `trunk/readme.txt` muss mit dem veröffentlichten Tag übereinstimmen (`Stable tag: 1.3.1`).

5. Nach dem Commit erscheinen Banner und Screenshots auf der Plugin-Seite nach Cache-Aktualisierung (oft innerhalb weniger Minuten, gelegentlich länger).

## Live Preview (WordPress Playground)

`assets/blueprints/blueprint.json` steuert den Button „Live Preview“ auf der Plugin-Seite. Der Blueprint meldet den Besucher an, installiert das Plugin aus dem Verzeichnis und legt Demo-Daten an: 240 Leserkommentare (davon 40 unfreigegeben), 160 Spam, 12 Pingbacks und 3 Editor-Notizen. Die Startseite ist **Werkzeuge → Delete & Disable Comments**.

- Der Blueprint liegt im SVN unter `/assets/blueprints/blueprint.json` (wird mit Schritt 3 übertragen).
- Solange die Vorschau nicht öffentlich ist, sehen nur Committer den Button „Test Preview“. Für alle Besucher sichtbar wird sie, wenn ein Committer die Vorschau im „Advanced View“ der Plugin-Seite auf „public“ setzt.
- `npm test` prüft den Blueprint statisch (`tests/php/test-wporg-listing.php`).
- Lokaler Echttest mit der offiziellen Playground-CLI:

  ```bash
  npx @wp-playground/cli@latest server --port=9400 --blueprint=wordpress-org/assets/blueprints/blueprint.json
  ```

  Danach `http://127.0.0.1:9400/wp-admin/tools.php?page=delete-disable-comments` öffnen.

## Hinweise

- Screenshots und Banner nutzen englische UI-Texte (breitere Reichweite im Verzeichnis).
- Die aktuelle Admin-Oberfläche ist auf Deutsch vollständig übersetzt. Andere mitgelieferte Locales können bei neuen Meldungen auf Englisch zurückfallen.
- Review-Feedback von WordPress.org ist im Repo unter `documentation/archive/wordpress-org-review-feedback.md` archiviert.

## Mehrsprachigkeit (EU)

### Plugin-Oberfläche (Admin-UI)

| Aspekt | Strategie |
|--------|-----------|
| Quellsprache im Code | Englisch (`msgid` in PHP/JS) — WordPress-i18n-Standard |
| Mitgelieferte Locales | `de_AT`, `de_DE` sowie weitere EU-Locale-Dateien (`.po` + kompilierte `.mo` im Ordner `languages/`) |
| Automatisches Laden | Ab WordPress 6.8 findet Core die Dateien in `languages/` über den Header `Domain Path`. Für ältere Versionen ruft das Plugin `load_plugin_textdomain()` auf. |
| Vorrang | Ein Sprachpaket von translate.wordpress.org geht immer vor, und zwar als Ganzes: Dort fehlende Texte erscheinen englisch, auch wenn die mitgelieferte Datei sie enthält. |
| Englische Sites | Keine `.mo` nötig — Quellstrings werden direkt angezeigt |
| Weitere EU-Sprachen | 22 Sprachen, maschinell übersetzt und nicht von Muttersprachlern geprüft. `npm test` meldet fehlende Texte, neue Texte also immer in allen Sprachen ergänzen. |

**Übersetzungen kompilieren** (nach Änderungen an `.po`-Dateien):

```bash
cd wp-content/plugins/delete-disable-comments/languages
for po in delete-disable-comments-*.po; do
  msgfmt -c -o "${po%.po}.mo" "$po"
done
```

Alternativ: `wp i18n make-mo languages/` (WP-CLI, falls installiert).

**Neue Strings extrahieren** (optional):

```bash
wp i18n make-pot wp-content/plugins/delete-disable-comments \
  wp-content/plugins/delete-disable-comments/languages/delete-disable-comments.pot \
  --domain=delete-disable-comments
```

### WordPress.org-Listing (Plugin-Verzeichnis)

| Bereich | DE/EN möglich? | Hinweis |
|---------|----------------|---------|
| `readme.txt` im SVN-`trunk/` | **Primär Englisch (Pflicht)** | WordPress.org erwartet englische Plugin-Beschreibung, FAQ, Changelog |
| Deutsche Plugin-Seite auf wordpress.org | **Ja, über GlotPress** | Autor und Community können unter [translate.wordpress.org – delete-disable-comments](https://translate.wordpress.org/projects/wp-plugins/delete-disable-comments) die `readme`-Strings ins Deutsche übersetzen; `wordpress-org/readme-de_DE.txt` ist ein älterer redaktioneller Entwurf mit formeller Anrede und darf nicht ungeprüft für `de/default` importiert werden. |
| Plugin-Name im Verzeichnis | Englisch (offizieller Name) | Lokalisierter Anzeigename nur über GlotPress, falls vorhanden |
| Banner, Icon, Screenshots | Englisch (aktuell) | Englische UI in Screenshots reicht für globale Reichweite; **optionale DE-Screenshots** können ergänzt werden, sind aber nicht zwingend |
| Plugin-ZIP (Release-Tag) | Enthält `.mo`-Dateien | Endnutzer mit deutscher WordPress-Installation sehen die übersetzte Admin-UI automatisch |

**Kurzantwort:** Die Plugin-UI kann über `.po`/`.mo` in mehreren EU-Sprachen ausgeliefert werden. Die wordpress.org-**Listing**-Beschreibung bleibt primär Englisch; lokalisierte Varianten entstehen über translate.wordpress.org, nicht über eine zweite `readme.txt` im Plugin-Tag.

### Deutsche GlotPress-Übersetzung für 1.1.0 (24.09.2026)

Am 24.09. wurden 44 Readme- und 37 Admin-Vorschläge eingereicht und nach Prüfung der deutschen [Polyglots-Regeln](https://de.wordpress.org/team/handbook/polyglots-team/hilf-mit-bei-der-uebersetzung/wie-die-deutsche-community-pte-rechte-vergibt/) wieder zurückgezogen. Die Entwürfe verwendeten teils die Anrede „Sie“, während `de/default` die Anrede „du“ verlangt. Die ungeprüften PO-Dateien wurden aus dem Repository entfernt; keine dieser Einreichungen wurde freigegeben.

Nach der Rücknahme zeigte das [Readme-Projekt](https://translate.wordpress.org/projects/wp-plugins/delete-disable-comments/stable-readme/de/default/) 44 unübersetzte, 41 wartende und 1 freigegebenen Eintrag. Das [Stable-Projekt](https://translate.wordpress.org/projects/wp-plugins/delete-disable-comments/stable/de/default/) zeigte 37 unübersetzte, 26 wartende und 8 freigegebene Einträge. „Wartend“ bedeutet noch **nicht**, dass der Text auf WordPress.org oder in einem Sprachpaket veröffentlicht ist. Vor einem neuen Vorschlag Glossar, Style Guide, Inhalt und technische Platzhalter menschlich prüfen; danach kann eine deutsche PTE/GTE die Texte freigeben. Den Live-Status vor der Arbeit neu prüfen.

Die mitgelieferte lokale deutsche `.mo`-Datei ist von diesem GlotPress-Status unabhängig. Der [Test- und Messbericht](../documentation/2026-09-24-product-followup.md) enthält Details und die noch offenen redaktionellen Schritte.
