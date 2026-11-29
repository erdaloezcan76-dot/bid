# Einnahmen-Übersicht

BrauchIchDoch → Einnahmen zeigt Provisionen der letzten 12 Monate je Monat, je Partner und je Produktwelt. **Bestätigt**, **offen** und **abgelehnt** stehen immer in getrennten Spalten. Klicks der letzten 30 Tage stehen daneben, sie sind aber keine Einnahmen.

## Awin (automatisch)
Täglicher Abruf der Buchungen der letzten 31 Tage über die Awin Transactions API. Zugangsdaten nur in `wp-config.php` oder als Umgebungsvariable, nie in der Datenbank oder im Repository:

```php
define( 'BID_AWIN_API_TOKEN', '[PLATZHALTER]' );
define( 'BID_AWIN_PUBLISHER_ID', '[PLATZHALTER]' );
```

Statuszuordnung: `approved` → bestätigt, `pending` → offen, `declined`/`deleted` → abgelehnt. Eine Buchung wird bei jedem Abruf aktualisiert (gleiche Buchungsnummer). Fehlt eine Angabe oder schlägt der Abruf fehl, bleibt alles unverändert und die Seite zeigt den Grund.

## Amazon und andere Partner (von Hand)
Monatswerte aus dem Bericht des Partners erfassen: Partner, Monat, optional Welt, Status, Betrag. Ein neuer Wert für dieselbe Kombination ersetzt den alten. Amazon-Einnahmen werden höchstens einer Welt zugeordnet, nie einem einzelnen Artikel.

## Schätzungen
Erst, wenn genug bestätigte Einnahmen und Klicks vorliegen (Chancenmonitor, Phase 2). Bis dahin zeigt die Seite keine Schätzwerte.
