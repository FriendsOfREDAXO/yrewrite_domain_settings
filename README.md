# YRewrite Domain Settings

Globale Daten pflegen, die auf keiner einzelnen Seite stehen: Kontaktdaten,
Logo, Footer-Text, Profil-Links, Hinweisbanner. Ähnlich wie Sprog, aber mit
allem, was YForm an Feldern bietet — Editor, Schalter, Medien, Auswahllisten —
verteilt auf Tabs und je Domain und Sprache getrennt.

Ausgegeben werden die Werte über eine PHP-API oder eine Template-Variable.

## Umstieg von 2.3.0

> [!IMPORTANT]
> **Breaking Changes — nach dem Update die Rollen anpassen.** Redakteure
> brauchen das neue Recht „Domaineinstellungen bearbeiten"
> (`yrewrite_domain_settings[]`) **und** ihre Domains in der Rolle, sonst
> kommen sie nicht mehr an die Werte. Gepflegt wird im Menü unter
> **Domaineinstellungen**; YForms Tabellenseite bleibt für diese Tabellen
> Admins vorbehalten, auch in Relations-Popups.

Die Umstellung der Daten läuft automatisch.

**Neu sind zwei Dinge:** Werte können je **Sprache** gepflegt werden, und die
Felder lassen sich auf mehrere **Tabs** verteilen. Beides ist optional. Wer
nichts einrichtet, arbeitet weiter wie bisher: ein Tab, eine Sprache.

**Im Frontend ändert sich nichts.** `yrewrite_domain_settings::getValue()`,
`getAllowedDomains()` und `REX_DOMAIN_SETTING` verhalten sich wie vorher,
inklusive der rohen, nicht escapten Ausgabe von `REX_DOMAIN_SETTING`. Neu
hinzugekommen ist `REX_DOMAIN_VALUE`, das standardmäßig escapt — für neuen
Code die bessere Wahl, die alte Variable bleibt erhalten.

Die Felder und ihre Inhalte bleiben unverändert, ebenso die vergebenen
Domain-Rechte. Was das Update im Einzelnen tut, steht im
[CHANGELOG](https://github.com/FriendsOfREDAXO/yrewrite_domain_settings/blob/master/CHANGELOG.md).

## Daten

Die Seite, auf der Werte gepflegt werden. Oben wird die Domain gewählt, rechts
daneben die Sprache, darunter liegen die Tabs.

![Die Seite „Daten“: Domainauswahl, Sprachumschalter und die Felder eines Tabs](assets/help/data.png)

Domain- und Sprachauswahl erscheinen nur, wenn es etwas zu wählen gibt. Bei
einer Domain und einer Sprache zeigt die Seite direkt das Formular.

Ein leer gelassenes Feld wird aus der Fallback-Sprache derselben Domain
übernommen. Domains erben nicht voneinander — jede Domain steht für sich.

## Einstellungen

Ein **Tab** ist eine eigene YForm-Tabelle mit eigenen Feldern. Mehrere Tabs
trennen thematisch, was sonst in einem langen Formular stünde, und lassen sich
einzeln berechtigen: Wer eine Tabelle nicht bearbeiten darf, sieht den Tab
nicht.

![Die Seite „Einstellungen“: Tabs mit ihrer Domain-Zuordnung und das Fallback-Panel](assets/help/settings.png)

Jeder Tab kann **einer oder mehreren Domains zugeordnet** werden. Die Zuordnung
bestimmt, wo der Tab gilt: Dort wird er zur Bearbeitung angeboten, und nur dort
werden seine Werte im Frontend ausgegeben. Keine Auswahl bedeutet: alle
Domains. Nimmt man einem Tab eine Domain weg, bleiben die Werte gespeichert und
sind mit der Domain unverändert zurück.

Umbenennen ändert nur die Beschriftung, nicht den Tabellennamen — an ihm hängen
die Berechtigungen. Löschen entfernt die Tabelle samt Inhalt und erfolgt mit
Rückfrage; der Haupt-Tab lässt sich nicht löschen.

Im Panel **Fallback** wird die Sprache gewählt, aus der leere Werte bedient
werden. Führt eine Domain diese Sprache nicht, greift ihre Startsprache.

Im Panel **Name in der Navigation** lässt sich „Domaineinstellungen" im
Hauptmenü und in der Seitenüberschrift ersetzen, etwa durch „Globale Daten".
Der Name gilt für alle Backend-Sprachen; leer gelassen erscheint wieder der
übersetzte. Die Rechtebezeichnung in der Rollenverwaltung bleibt
„Domaineinstellungen bearbeiten".

## Migration

Kopiert gepflegte Werte von einer Domain oder Sprache auf eine andere,
wahlweise für einen Tab oder für alle. Gedacht zum Aufsetzen einer neuen
Domain. Vorhandene Werte im Ziel werden überschrieben, deshalb mit Rückfrage.
Quelle und Ziel müssen Domain und Sprache sein, die der Benutzer ohnehin
bearbeiten darf.

![Die Seite „Migration“: Werte von Domain zu Domain übertragen und der Import aus global_settings](assets/help/migration.png)

## Globale Einstellungen importieren

Steht auf der Seite **Migration**, sobald das Addon `global_settings`
installiert und aktiviert ist. Überträgt dessen Felder und Werte in einen Tab
dieses Addons; Sprachen werden eins zu eins übernommen, der `glob_`-Präfix
entfällt aus den Feldnamen.

Zuerst erscheint eine **Vorschau**: je Feld, was daraus wird und was Handarbeit
braucht. Erst der zweite Knopf schreibt. Das ist nötig, weil der Import den
Ziel-Tab ersetzt — vorhandene Felder und Werte darin werden gelöscht.

Nicht automatisch übernommen werden Auswahllisten aus SQL-Abfragen (YForm
erwartet Spalten `value` und `label`), Farbwähler (der Wert bleibt, das
Bedienelement hat kein Gegenstück) und selbst angelegte Feldtypen. **Callbacks
werden nicht importiert**; ihr Code steht vollständig in der Vorschau, damit er
nicht verloren geht.

## Verwendung im Frontend

```php
use FriendsOfRedaxo\DomainSettings\DomainSettings;

DomainSettings::get('footer_text');               // aktuelle Domain und Sprache
DomainSettings::get('footer_text', 'kein Text');  // mit Standardwert
DomainSettings::get('footer_text', null, 2, 1);   // explizit Domain 2, Sprache 1
DomainSettings::getAll();                         // alle Werte, für Fragmente
```

In Templates und Modulen als Variable:

```
REX_DOMAIN_VALUE[key="footer_text"]
REX_DOMAIN_VALUE[key="footer_html" output="html"]
```

`REX_DOMAIN_VALUE` escapt die Ausgabe standardmäßig, `output="html"` gibt sie
roh aus. `DomainSettings::get()` liefert immer den rohen Wert; dort setzt der
Aufrufer `rex_escape()` selbst.

Ist ein Schlüssel unbekannt, kommt `null` zurück beziehungsweise der übergebene
Standardwert. Im Debug-Modus erscheint stattdessen ein sichtbares `{{ key }}`.

Die API benötigt keinen aktuellen Artikel und funktioniert
deshalb auch in Cronjobs, Console-Commands und E-Mail-Templates.

## Rechte

- `yrewrite_domain_settings[]` — darf Werte bearbeiten
- Domains über `yrewrite_domains` im Benutzerprofil
- Sprachen über die REDAXO-Sprachrechte (`clang`)
- Tabs über YForms `yform_manager_table_edit`

Ohne Berechtigung für mindestens eine Domain und einen Tab bleibt die Seite
gesperrt. **Einstellungen**, **Migration** und **Hilfe** sind Administratoren
vorbehalten.

## Schutz

Drei Stellen, an denen das Addon eingreift, damit ein Klick im Backend keinen
Schaden anrichtet:

- **Felder löschen im Table Manager.** YForms „aktualisieren mit
  Feldlöschung" würde auf diesen Tabellen `domain_id` und `clang_id`
  entfernen — genau die Spalten, die bestimmen, welche Zeile geschrieben wird.
  Der Aufruf wird auf diesen Tabellen abgefangen.
- **Dieselben Spalten als Formularfeld.** YForm bietet an, jede Spalte ohne
  Feld in eines zu verwandeln. Ein Formular, das `domain_id` oder `clang_id`
  mitschickt, könnte in eine fremde Domain schreiben; das Angebot wird auf
  diesen Tabellen deshalb entfernt.
- **Medienpool.** Ein Bild, das in den Werten verwendet wird, meldet sich über
  `MEDIA_IS_IN_USE` als belegt und lässt sich nicht mehr löschen.

Die Ausgabe ist davon getrennt: `REX_DOMAIN_VALUE` escapt standardmäßig,
`REX_DOMAIN_SETTING` gibt aus Kompatibilitätsgründen weiter roh aus.

## Deinstallieren

Beim Deinstallieren werden die Wertetabellen und ihre YForm-Registrierung
entfernt — die gepflegten Werte sind damit weg. Eine Tabelle wird nur
angefasst, wenn sie `domain_id` und `clang_id` trägt, eine Projekttabelle mit
gleichem Präfix bleibt also stehen. Was gelöscht wurde, steht im `system.log`.

## REST-API (optional)

Mit installiertem [api-Addon](https://github.com/FriendsOfREDAXO/api) stehen die
Werte über HTTP bereit, mit aufgelöster Fallback-Kette:

```
GET   /api/domain-settings              alle Tabs
GET   /api/domain-settings/<tab>        ein Tab
PATCH /api/domain-settings/<tab>        Werte ändern
      ?domain_id=1&clang_id=2           optional, domain_id bei PATCH Pflicht
```

```json
{
  "data": { "company_slogan": "Wir bauen Sägen", "logo": "logo.svg" },
  "meta": { "domain_id": 1, "clang_id": 2 }
}
```

Beim Lesen gelten ohne Parameter die erste Domain und deren Fallback-Sprache.
Ohne angelegte Domain ist `domain_id` auch bei `PATCH` entbehrlich. Ein Tab, der der
angefragten Domain nicht zugeordnet ist, liefert nichts; `meta.assigned` sagt,
ob ein leeres `data` daran liegt.

## IDE-Unterstützung

`console domain-settings:ide-helper` schreibt eine `.phpstorm.meta.php` mit
allen Feldnamen, sodass `DomainSettings::get()` sie vervollständigt.

Im Debug-Modus geschieht das automatisch: beim Leeren des Caches und beim
Bearbeiten der Felder eines Tabs im YForm Table Manager. Ein neu angelegtes
Feld steht damit sofort zur Verfügung.

## Anforderungen

- REDAXO ^5.17
- PHP ^8.1
- YForm ^5.0
- yrewrite ^2.5

Ohne angelegte yrewrite-Domain läuft alles auf Domain 0 — das Addon
verhält sich dann wie eine Sammlung globaler Werte.

## Entwicklung

`console domain-settings:test` führt die Testsuiten aus. Änderungen stehen im
[CHANGELOG](https://github.com/FriendsOfREDAXO/yrewrite_domain_settings/blob/master/CHANGELOG.md).

## Bugtracker

[Issue anlegen](https://github.com/FriendsOfREDAXO/yrewrite_domain_settings/issues)

## Autor

**Friends Of REDAXO**

* https://www.redaxo.org
* https://github.com/FriendsOfREDAXO

## Projekt-Lead

* [Marco Hanke](https://github.com/marcohanke)

## Credits

Danke an:

* [Daniel Steffen](https://github.com/novinet-dsteffen) // first release

## Lizenz

MIT — siehe [LICENSE](https://github.com/FriendsOfREDAXO/yrewrite_domain_settings/blob/master/LICENSE)
