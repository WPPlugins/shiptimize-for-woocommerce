<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
return array(
    'automaticexport' => 'Automatischer Export',
    'automaticexportdescription' =>  'Alle Aufträge mit dem folgenden Status automatisch an Shiptimize senden',
    'Credentials' => 'Berechtigungsnachweise',
    'Export' => 'Exportieren',
    'Export to' => 'Exportieren nach Shiptimize',
    'settings' => 'Einstellungen',
    'Settings' => 'Einstellungen',
    'help' => 'Hilfe',
    'No pickup points returned by the carrier for this address' => "Keine Abholpunkte vom Spediteur für diese Adresse zurückgegeben",
    'Export Preset Orders' => 'Voreingestellte Bestellstatus exportieren',
    'Export Preset Orders to' =>  'Aufträge exportieren nach Shiptimize',
    'printlabel' => 'Etikett drucken',
    'If you do not have a %s account' => 'Wenn Sie kein %s-Konto haben',
    'Click Here' => 'hier klicken',
    'Public Key' => 'Öffentlicher API-Schlüssel',
    'Private Key' => 'Privater API-Schlüssel',
    'A new token will be automatically requested when this one expires' => 'Ein neues Token wird automatisch angefordert, wenn dieses abläuft.',
    'exportdescription' => 'In der Bestellübersicht gibt es zwei Möglichkeiten, Bestellungen an Shiptimize zu exportieren:

<p><b>Voreingestellte Bestellstatus nach Shiptimize exportieren</b><br/>
Mit dieser Schaltfläche exportiert das Plugin alle Bestellungen mit einem Status, der dem in den Plugin-Einstellungen eingestellten Bestellstatus entspricht, auf einmal.</p>

<p><b>Export nach Shiptimize</b><br/>
Diese Option befindet sich in der Dropdown-Liste "Massenaktionen". Diese Aktion exportiert alle Aufträge, die in der Auftragsübersicht mit einem Häkchen versehen sind, unabhängig vom Status.</p>',
    'statusdescription' => "In der Bestellübersicht fügt das Plugin eine zusätzliche Spalte mit dem Namen 'Shiptimize Status / Aktion' hinzu. In dieser Spalte wird ein Status pro Auftrag angezeigt.
<br/><b>Bewegen Sie den Mauszeiger über das Statussymbol, um den Exportverlauf der Bestellung zu sehen</b><br/><br/>Der Exportstatus wird im Folgenden aufgeführt',
	'When you click \"Export Preset Orders\" in the orders view, export all orders not exported successfully, with status' => 'Wenn Sie in der Auftragsansicht auf \"Vordefinierte Aufträge exportieren\" klicken, werden alle Aufträge, die nicht erfolgreich exportiert wurden, mit dem Status",
    'Status' => 'Status',
    'notexporteddescription' => 'Bestellung nicht exportiert',
    'successdescription' => 'Bestellung erfolgreich exportiert',
    'exporterrordescription' => 'Bestellung wurde <u>mit Fehlern exportiert</u>',
    'notprinteddescription' => 'Noch kein Versandetikett',
    'printsuccesseddescription' => 'Versandetikett erfolgreich erstellt',
    'printerrordescription' => 'Anforderung von Versandetiketten <u>führte zu Fehlern</u>',

    'labeltermsintro' => "<p>Neben der Möglichkeit, Sendungen manuell oder automatisch nach Shiptimize zu exportieren und von dort aus Etiketten zu erstellen, ist es auch möglich, Etiketten direkt aus WooCommerce heraus zu erstellen.</p>
        <p>Wenn Sie dies wünschen, müssen Sie auf der Registerkarte \"Einstellungen\" das Kontrollkästchen unter \"Versandetiketten aus WooCommerce erstellen\" aktivieren.</p>  
        <p>Um Etiketten aus der Auftragsübersicht zu erstellen, klicken Sie auf die Schaltfläche \"Etikett drucken\": </p>",
    'labelterms' => 'In diesem Moment geschieht Folgendes:<br/>
    <ol class=\"Shiptimize-list\">
	<li>Die Bestelldaten werden nach Shiptimize exportiert, so dass nach erfolgreicher Übermittlung ein Versandetikett an WooCommerce zurückgeschickt werden kann.</li>
	<li>Das Format des zurückgesendeten Versandetiketts kann in der Shiptimize Versandplattform über "Einstellungen" > "Druckeinstellungen" > "Etikettendruckformat" eingestellt werden.</li>
	<li>Falls ein Bestellung nicht exportiert werden kann, wird eine Fehlermeldung mit zusätzlichen Informationen darüber ausgegeben, warum der Export nicht erfolgreich war.</li>
	<li>Falls eine Bestellung bereits exportiert wurde, aber noch kein Versandetikett erstellt wurde, werden die Bestelldaten erneut gesendet. Alle Änderungen der Adresse werden aktualisiert.</li>
	<li>Hat sich der Käufer in der Kaufabwicklung für einen bestimmten Versanddienstleister und mögliche Versandoptionen entschieden, werden diese Auswahl(en) bei der Erstellung eines Versandetiketts berücksichtigt.</li>
	<li>Wenn keine Auswahl für einen bestimmten Versanddienst und mögliche Versandoptionen getroffen wurde, wird automatisch der Versanddienst ausgewählt, wie er in der Shiptimize Versandplattform unter "Einstellungen" > "Standardeinstellungen" > "Versandart" > "Standardversandart" eingestellt ist.</li>
	<li>Wenn unter "Standardversandart" kein Versanddienst ausgewählt ist, wird automatisch der erste verfügbare Versanddienst ausgewählt.</li>
	</ol>',
    'labelbuttondescription' => 'Um einen Etikettendruck auszulösen, klicken Sie in der Auftragsliste auf die Schaltfläche Etikett',
    'Could not geolocate your address, please confirm that the address is correct' => "Konnte Ihre Adresse nicht geolokalisieren, bitte überprüfen Sie, ob die Adresse korrekt ist",
    'Please fill in all required address fields before selecting a pickup location' => "Bitte füllen Sie alle erforderlichen Adressfelder aus, bevor Sie einen Abholort auswählen",
    'Something went wrong while searching for pickup points. Please verify your address or try again.' => 'Beim Suchen nach Abholpunkten ist ein Fehler aufgetreten. Bitte überprüfen Sie Ihre Adresse oder versuchen Sie es erneut.',
    'No pickup points found for the provided address.' => 'Keine Abholpunkte für die angegebene Adresse gefunden.',
    "The" => "Die ",
    "Closest" => " nächstgelegenen Punkte zur angegebenen Position:",
    "Distance" => "Entfernung",
    'Meter' => 'Meter',
    'order'  => 'Bestellung',
    'label'  => 'Versandetikett',
    'If a google key is provided the map served will be a google map else an openmap will be shown' => 'Wenn ein Google-Schlüssel angegeben wird, wird eine Google-Karte angezeigt, andernfalls eine OpenMap.',
    'Carriers Available In your contract' => 'Verfügbare Versandoptionen In Ihrem Vertrag',
    'Has Pickup' => 'Hat Pickup',
    'You can add them to' => 'Sie können die oben genannten Versandoptionen hin fügen zu den',
    "Don't forget to set the appropriate cost for each carrier if you don't have free shipping for all orders" => 'Vergessen Sie nicht, die richtigen Gebühren einzustellen.',
    'shipping zones' => 'Versandzonen',
    'printlabeltitle' => 'Versandetikett drucken',
    'labelagree' => 'Ich habe den Hilfeabschnitt auf der nächsten Registerkarte gelesen und verstehe, wie Versandetiketten von WooCommerce gedruckt werden.',

    'labelbulkprintitle' => 'Etikett im Massendruck',
    'labelbulkprint' => 'Wenn Sie Etiketten für mehrere Bestellungen auf einmal drucken möchten. In der Auftragsliste:
    <ol class="Shiptimize-list">
    <li>Wählen Sie die Aufträge aus, für die Sie ein Etikett drucken möchten </li>
    <li>Wählen Sie Shiptimize: Etikett drucken aus der Dropdown-Liste der Mehrfachaktionen aus.</li>
    <li>Klicken Sie auf "Übernehmen".</li>
    </ol>',

    "Monday" => "Montag",
    "Tuesday" => "Dienstag",
    "Wednesday" => "Mittwoch",
    "Thursday" => "Donnerstag",
    "Friday" => "Freitag",
    "Saturday" => "Samstag",
    "Sunday" => "Sonntag",

    'Map' => "Karte",
    'List' => "Liste",

    'Shiptimizesettings' => 'Shiptimize-Einstellungen',
    'menu_settings' => 'Shiptimize-Einstellungen',

    'pickupbehaviour' => 'Die Auswahl eines Pickup-Points ist',
    'pickuppointbehavior0' => 'Optional',
    'pickuppointbehavior1' => 'Obligatorisch',
    "Search" => "Suche",
    'pickuppointbehavior2' => 'Nicht anzeigen',
    'mandatorypointmsg' => "Bitte wählen Sie einen Abholort oder eine andere Versandoption",
    'pickuppointsoptions' => "Paketshop",
    'extraoptions' => 'zusätzliche Optionen',
    'service_level' => 'Serviceniveau',
    'cashservice' => 'Lieferung gegen Nachnahme',
    'sendinsured' => 'versichert',
    'hidenotfree' => 'Wenn mindestens eine Versandmethode mit Kosten 0 verfügbar ist, werden alle Versandmethoden mit Kosten > 0 ausgeblendet.',
    'useapititle' => 'WP API verwenden',
    'usewpapi' => "Verwenden Sie die API von woordpress, um Aktualisierungen von Bestellungen zu senden.
 <br/><small>Weitere Informationen finden Sie auf der Registerkarte Hilfe</small>",
    'useapihelp' => '<p>Wenn Sie den Auftragsstatus so konfiguriert haben, dass er bei bestimmten Ereignissen automatisch aktualisiert wird (beim Import, bei der Erstellung des Etiketts und/oder bei der Lieferung), Sie aber bei den Aktualisierungen der Sendungsverfolgung in Ihrem Shiptimize-Konto "nicht gefunden" sehen, führen Sie bitte die folgenden Schritte aus:
<ol>
    <li>Aktivieren Sie die Option "WordPress-API für Auftragsaktualisierungen verwenden" unten.%s </li>
    <li>Gehen Sie zu Ihrem Shiptimize-Konto und erstellen Sie neue Schlüssel unter "Einstellungen" > "Integrationen" > "Schlüsselverwaltung" und aktivieren Sie die Schlüssel.</li>
    <li>Fügen Sie diese neuen Schlüssel in das Feld Shiptimize Credentials in den Shiptimize-Einstellungen hier in WordPress ein und klicken Sie auf die Schaltfläche "Änderungen speichern".</li>
</ol>',
    'hideifclasspresent' => 'Wenn mindestens ein Artikel im Warenkorb diese Klassen enthält, zeigen Sie diese Methode nicht an',
    'exportvirtualtitle' => 'Virtuelle Produkte und virtuelle Aufträge',
    'exportvirtualorders' => 'Exportaufträge, die nur virtuelle Produkte enthalten',
    'exportvirtualproducts' => 'Beim Exportieren virtuelle Produkte an Bestellungen anhängen',
    'mapfieldmandatory' => 'obligatorisch. Bitte definieren Sie einen Wert.',
    'multiorderlabelwarn' => 'Wenn Sie mehr als ein Etikett gleichzeitig drucken möchten, verwenden Sie bitte die Anwendung',
    'Select' => 'Ausgewählte',
    "Selected" => "Ausgewählte",
    'Choose Pickup Location' => 'Abholort wählen',
    'hidenotfreeheadtitle' => 'Versandmethoden ausblenden',
    'hidenotfreetitle' => 'Versandmethoden ausblenden',


    // Pickup map rebuild — strings the old map had no equivalent for.
    'away' => 'entfernt',
    'Close' => 'Schließen',
    'Closed' => 'Geschlossen',
    'Collapse the list' => 'Liste einklappen',
    'Unselect this pickup point?' => 'Diese Abholstelle abwählen?',
    'Drop a pin' => 'Markierung setzen',
    'Show more of the list' => 'Mehr der Liste anzeigen',
    'Hide hours' => 'Öffnungszeiten ausblenden',
    'Keep it' => 'Behalten',
    'min walk' => 'Min. zu Fuß',
    'Select a pickup point' => 'Abholstelle auswählen',
    'Name' => 'Name',
    'of' => 'von',
    'Open weekend' => 'Am Wochenende geöffnet',
    'pickup points' => 'Abholstellen',
    'Tap the map to search that spot' => 'Tippen Sie auf die Karte, um dort zu suchen',
    'Recently used' => 'Zuletzt verwendet',
    'search or move the map to refine' => 'suchen oder Karte verschieben zum Eingrenzen',
    'Remove' => 'Entfernen',
    'Searching…' => 'Suche…',
    'Show hours' => 'Öffnungszeiten anzeigen',
    'Show the full list' => 'Vollständige Liste anzeigen',
    'Try again' => 'Erneut versuchen',
    'Type' => 'Art',
    'Unselect' => 'Abwählen',
    'Updating…' => 'Wird aktualisiert…',
    'Use' => 'Verwenden',
    'Use my location' => 'Meinen Standort verwenden',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Loading pickup points...' => 'Abholstellen werden geladen...',
    'Displaying' => 'Anzeige',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
    'Point type' => 'Art der Abholstelle',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
    'Selected Pickup' => 'Ausgewählte Abholstelle',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'closestbadge' => 'Am nächsten',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Confirm selection' => 'Auswahl bestätigen',
    'Location access is blocked. Allow it in your browser, or type a postcode above.' => 'Der Standortzugriff ist blockiert. Erlauben Sie ihn in Ihrem Browser oder geben Sie oben eine Postleitzahl ein.',
    'Getting your location took too long. Try again, or type a postcode above.' => 'Das Ermitteln Ihres Standorts hat zu lange gedauert. Versuchen Sie es erneut oder geben Sie oben eine Postleitzahl ein.',
    'We could not get your location. Type a postcode above instead.' => 'Wir konnten Ihren Standort nicht ermitteln. Geben Sie oben eine Postleitzahl ein.',
    'Your browser cannot share your location on this page. Type a postcode above instead.' => 'Ihr Browser kann Ihren Standort auf dieser Seite nicht teilen. Geben Sie oben eine Postleitzahl ein.',
    'Your location' => 'Ihr Standort',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
    'Pickup point' => 'Abholstelle',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Drag to search somewhere else' => 'Ziehen, um woanders zu suchen',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',

    // Google Maps option (settings page).
    'Google Maps' => 'Google Maps',
    'Google Maps API key' => 'Google Maps API-Schlüssel',
    'Your own Google Maps key, restricted to your shop\'s website. With it the pickup map uses Google for the map, address search and suggestions, walking times and routes, and Street View; the shopper\'s address is sent to Google, anything your key does not allow falls back to the free map, and Google bills your Google account.' => 'Ihr eigener Google Maps-Schlüssel, auf die Website Ihres Shops beschränkt. Damit nutzt die Karte der Abholstellen Google für die Karte, die Adresssuche und Adressvorschläge, Gehzeiten und Fußwege sowie Street View; die Adresse des Kunden wird an Google gesendet, alles, was Ihr Schlüssel nicht erlaubt, fällt auf die kostenlose Karte zurück, und Google stellt die Kosten Ihrem Google-Konto in Rechnung.',
    'Server key for address checks' => 'Server-Schlüssel für Adressprüfungen',
    'A second Google key, restricted to the Address Validation API, used only by your shop\'s server to check addresses and never sent to the shopper\'s browser.' => 'Ein zweiter Google-Schlüssel, auf die Address Validation API beschränkt, den nur der Server Ihres Shops zur Adressprüfung verwendet und der nie an den Browser des Kunden gesendet wird.',
    'Map ID' => 'Karten-ID',
    'Optional Map ID from your Google Cloud console, which lets the Google map use Google\'s newer markers; leave it empty to keep the current markers.' => 'Optionale Karten-ID aus Ihrer Google Cloud Console, mit der die Google-Karte die neueren Markierungen von Google nutzt; lassen Sie das Feld leer, um die aktuellen Markierungen zu behalten.',
    'Map type' => 'Kartentyp',
    'Satellite' => 'Satellit',
    'Terrain' => 'Gelände',
    'Map style' => 'Kartenstil',
    'Standard' => 'Standard',
    'Silver' => 'Silber',
    'Retro' => 'Retro',
    'Night' => 'Nacht',
    'Saved' => 'Gespeichert',
    'Remove the saved server key' => 'Gespeicherten Server-Schlüssel entfernen',
    'A Google key can contain only letters, digits, "-" and "_" (10 to 100 characters).' => 'Ein Google-Schlüssel darf nur Buchstaben, Ziffern, "-" und "_" enthalten (10 bis 100 Zeichen).',
    'A Map ID can contain only letters, digits, "-" and "_" (up to 64 characters).' => 'Eine Karten-ID darf nur Buchstaben, Ziffern, "-" und "_" enthalten (bis zu 64 Zeichen).',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
    'Street View' => 'Street View',
    'Close Street View' => 'Street View schließen',
    'Walking route' => 'Fußweg',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
    'Directions' => 'Route',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
    'Labels' => 'Beschriftungen',
    'Colours' => 'Farben',
    'Clean' => 'Schlicht',
    // Pickup map logging switch (map logging AC-005).
    'Pickup map logging' => 'Protokoll der Abholpunktkarte',
    'Log how shoppers use the pickup map' => 'Protokollieren, wie Kunden die Abholpunktkarte nutzen',
    'The log records the actions in the pickup map (for example open, search, filter, a change of the map look, Street View and routes) and the IDs of the pickup points that the shopper looks at and selects. It does not record an address, typed text, the location of the shopper or who the shopper is.' => 'Das Protokoll erfasst die Aktionen in der Abholpunktkarte (zum Beispiel Öffnen, Suchen, Filtern, eine andere Kartenansicht, Street View und Routen) und die IDs der Abholpunkte, die der Kunde ansieht und auswählt. Es erfasst keine Adresse, keinen eingegebenen Text, keinen Standort des Kunden und nicht, wer der Kunde ist.',
    'Logging is off until you switch it on.' => 'Das Protokoll ist aus, bis Sie es einschalten.',
    'Your shop always sends us which pickup methods it has and which of them are on, also when logging is off. These are shop settings, not shopper data.' => 'Ihr Shop sendet uns immer, welche Abholmethoden er hat und welche davon eingeschaltet sind, auch wenn das Protokoll aus ist. Das sind Shop-Einstellungen, keine Kundendaten.',
    'Your shop sends the log to us usually once a day and deletes its own copy after at most %d days. We keep each map session for 90 days and the monthly totals for 5 years.' => 'Ihr Shop sendet das Protokoll in der Regel einmal am Tag an uns und löscht seine eigene Kopie nach höchstens %d Tagen. Wir bewahren jede Kartensitzung 90 Tage und die Monatssummen 5 Jahre auf.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Enter a postcode to find nearby pickup points.' => 'Geben Sie eine Postleitzahl ein, um Abholstellen in der Nähe zu finden.',
    'We couldn\'t locate this postcode. Check it or choose a location on the map.' => 'Wir konnten diese Postleitzahl nicht finden. Überprüfen Sie sie oder wählen Sie einen Ort auf der Karte.',
    'Showing an approximate location. Adjust the pin to search closer to you.' => 'Es wird ein ungefährer Standort angezeigt. Passen Sie die Markierung an, um näher bei Ihnen zu suchen.',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Wir konnten Ihre Adresse nicht automatisch lesen. Geben Sie oben eine Postleitzahl oder Stadt ein und drücken Sie Suchen, um Abholstellen in der Nähe zu finden.',
);