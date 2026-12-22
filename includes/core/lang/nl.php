<?php 
return array(    
    'shiptimizecolumntitle' => 'Status / Actie',
    'automaticexport' => 'Automatisch exporteren',
    'automaticexportdescription' => 'Verzend alle bestellingen met de volgende status automatisch naar Shiptimize',
    'A new token will be automatically requested when this one expires' => 'Een nieuwe token wordt automatisch aangevraagd wanneer deze vervalt',
    "api sent status" => "Status verzonden via API",
    "api sent trackingId:" => "TrackingID verzonden via API",
    'Carriers Available In your contract' => 'Beschikbare verzendservices in uw account',
    'Has Pickup' => 'Heeft Pickup',
    'Click' => 'Klik',
    'Choose Pickup Location' => 'Kies afhaallocatie',
    'geolocationfailed' => 'Kan de breedtegraad, lengtegraad voor adres niet ophalen',
    'Credentials' => 'API Sleutels',
    "Diferent carrier selected by the api" => "Automatisch een andere vervoerder geselecteerd door API",
    "Don't forget to set the appropriate cost for each carrier if you don't have free shipping for all orders" => "Vergeet niet om de juiste kosten in te stellen",
    "Error on Export" => "Fout bij exporteren",
    "Exported" => 'Geëxporteerd',
    'Export Preset Orders' => 'Exporteer pre-set orderstatussen naar Shiptimize',
    'Export Preset Orders to' => 'Exporteer orderstatussen  naar Shiptimize',
    'Export to' => 'Exporteer naar Shiptimize',
    "Search" => "Zoekopdracht",
    'expires at' => 'Vervalt op',
    'Invalid Credentials' => 'Ongeldige inloggegevens',
    'If a google key is provided the map served will be a google map else an openmap will be shown' => "Standaard weergeven wij een OpenMap kaart voor het weergeven van Shiptimize Pakketshops in de check-out. Voer een Google sleutel in indien weergave van een Google Maps kaart gewenst is. Voor een goede weergave dient <a href='%s' target='_blank'>Geocoding</a> ingeschakeld te zijn.",
    'if not opened' => 'indien niet geopend',
    'No pickup points returned by the carrier for this address' => 'Er worden voor dit adres geen ophaalpunten teruggekoppeld door de vervoerder',
    'Not Exported' => 'Niet geëxporteerd',
    'Pickup Point' => 'Afhaalpunt',
    'Private Key' => 'Geheime key',
    'Public Key' => 'Publieke key',
    'maptitle' => 'Selecteer een Afleverpunt',
    'Select' => 'Selecteer',
    'Selected Pickup' => 'Geselecteerd afhaalpunt',
    'shipping zones' => 'verzendzones',
    'Sent %d orders. <br/>Exported: %d <br/> With Errors: %d' => '%d bestellingen verzonden. <br/> Geëxporteerd: %d <br/> Met fouten: %d',
    "Unknown status of id" => 'Onbekende status van ID',
    "You can add them to" => " U kunt bovenstaande verzendservice(s) toevoegen aan",
    'When you click "Export Preset Orders" in the orders view, export all orders not exported successfully, with status' => 'Wanneer u klikt op "Exporteer pre-set orderstatussen naar Shiptimize" in uw bestellingenoverzicht exporteert u alle orders die niet succesvol zijn geëxporteerd, met status(sen)',
    'service_level' => 'Service level',
    'printlabel' => 'Genereer verzendlabel(s)',
    'printlabeltitle' => 'Verzendlabels aanmaken vanuit WooCommerce',
    'order'  => 'Order', 
    'label'  => 'Label', 
    'requestinglabel' => 'Label maken',
    'labelclick' => 'klik op % om uw label te krijgen als er geen nieuw venster geopend werd', 
    'labelprinted' => 'Etiket gedrukt',
    'labeltermsintro' => '<p>Naast dat het mogelijk is om zendingen handmatig of automatisch te exporteren naar Shiptimize van waaruit labels aangemaakt kunnen worden, is het ook mogelijk om labels direct vanuit WooCommerce aan te maken. </p>

<p>Mocht dit gewenst zijn, is het van belang om het vinkboxje onder ‘Verzendlabels aanmaken vanuit WooCommerce’ in de tab ‘Instellingen’ aan te zetten. </p>',
    'labelterms' =>'Op dat moment gebeurd het volgende: <ol class="shiptimize-list">
    <li> De ordergegevens worden geëxporteerd naar Shiptimize zodat bij een succesvolle aanmelding een verzendlabel teruggestuurd kan worden naar WooCommerce.</li>
    <li> Het formaat van het verzendlabel dat teruggestuurd wordt, kan ingesteld worden in het Shiptimize Shipping platform via "Instellingen" > "Printinstellingen" > "Label print formaat.</li>
    <li>In geval een order niet geëxporteerd kan worden, wordt een error melding met aanvullende informatie waarom de export niet gelukt is, teruggekoppeld.</li>
    <li>In geval een order al geëxporteerd was, maar nog geen verzendlabel aangemaakt is, worden de ordergegevens opnieuw verstuurd. Eventuele wijzigingen in het adres worden bijgewerkt.</li>
    <li>In geval de besteller in de checkout een keuze heeft gemaakt voor een bepaalde verzendserivice en eventuele verzendopties worden deze keuze(s) meegenomen bij het aanmaken van een verzendlabel</li>
    <li>In geval er geen keuze is gemaakt voor een bepaalde verzendservice en eventuele verzendopties, wordt automatisch de verzendservice gekozen zoals deze is ingesteld in het Shiptimize Shipping platform onder "Instellingen" > "Standaard Instellingen" > "Verzendingsmethode" > “Standaard verzendwijze”.</li>
    <li>Mocht in "Standaard verzendwijze" geen verzendservice hebben gekozen, wordt de eerst beschikbare verzendservice automatisch gekozen.</li>
    </ol>',
    'labelbuttondescription' => 'Om labels vanuit het Bestellingen overzicht aan te maken, klikt u op de ‘Print label’ knop:',
    'labelagree' => 'Ik heb de helpsectie in het volgende tabblad gelezen en ik begrijp hoe verzendlabels worden gegenereerd vanuit WooCommerce.',
    'labellocked' => 'Etiket afdrukken uitgeschakeld. Ga naar de shiptimize instellingen en controleer of u begrijpt hoe label afdrukken werkt',
    'labelbulkprintitle' => 'Verzendlabels in Bulk aanmaken in WooCommerce',
    'labelbulkprint' => 'Als u verzendlabels voor meer dan één bestelling tegelijk wilt aanmaken, doe dan het volgende:
    <ol class="shiptimize-list">
    <li>Selecteer in het Bestellingen overzicht alle orders waarvoor je verzendlabels wilt aanmaken</li>
    <li>Selecteer vanuit de Bulkacties dropdown Shiptimize: Genereer verzendlabel(s)’ </li>
    <li>Klik "Toepassen"</li>
    </ol>',
    'pickupbehaviour' => 'Pickup Point keuze', 
    'pickuppointbehavior0' => 'Optioneel',
    'pickuppointbehavior1' => 'Verplicht',
    'pickuppointbehavior2' => 'Niet weergeven',
    'mandatorypointmsg' => "Selecteer een afhaalpunt of kies een andere verzendmethode",
//  CREATE ACCOUNT FORM
    'Name' => 'Naam',
    'Phone' => 'Telefoon',
    'Do you Ship internationally?' => 'Verzend je internationaal?',
    'Average Monthly Shipments' => 'Gem. aantal zendingen per maand',
    'Create a %s Account' => 'Vraag jouw %s account aan!',
    'Please, complete this form so we can create a %s account customized to your store. We will send suggested carriers and negotiated rates directly to your e-mail within 24-48 hours (working days). Have questions? Contact us directly via' => 'Vul onderstaande formulier in en ontvang een op maat gemaakt voorstel voor je verzendsituatie! Heb je vragen? Neem dan contact op via ',
    'Shop Url' => 'Shop URL',
    'Yes' => 'Ja',
    'No' => 'Nee',


    'Request account' => 'Account aanvragen',
    'If you do not have a %s account' => 'Als u geen %s-account hebt',
    'Click Here' => 'Klik hier',
    'We have received your request and will contact you soon'=> 'We hebben uw verzoek ontvangen en nemen spoedig contact met u op',
    'Thank You' => 'Dank u wel',
    'All fields in the form are mandatory'=>'Alle velden in formulier verplicht vullen',
//  MANUALS
    'Download Manual' => 'Handleiding downloaden',
    'Dutch' =>'Nederlands',
    'English' => 'Engels',
    'setcredentials' => 'ongeldige sleutels! Bevestig in Shiptimize-instellingen als u ze correct hebt gekopieerd',
    'pickuppointsoptions' => "Afhaalpunten",
    'pickuppointsdisable' => "Toon deze optie niet aan uw klanten, neem de knop of kaart niet mee bij het afrekenen",
    'yes'=>'Ja',
    'no'=>'Nee',
    'service_level'=>'Service Level',
    'cashservice' => 'Cash Service',
    'sendinsured' => 'Insured',
    'extraoptions' => 'Extra Options',
    // WOO 

    'settings' => 'Instellingen',
    'help' => 'Help',
    'exporttitle' => 'Exporteren van bestellingen naar Shiptimize',
    'exportdescription' => '<p>Vanuit het bestellingen overzicht zijn er twee manieren waarop orders geëxporteerd kunnen worden naar Shiptimize:</p>
    <ul><li>
<b>Exporteer pre-set orderstatussen naar Shiptimize</b>: via deze button exporteert de plugin in één keer alle orders welke een status hebben die overeenkomt met de ingestelde orderstatus(sen) in de plugin settings
</li><li>
<b>Exporteer naar Shiptimize</b>: deze optie bevindt zich in de dropdown ‘Bulkacties’. Deze actie exporteert alle orders welke aangevinkt zijn in het bestellingen overzicht ongeacht de status.<p><b>Beweeg de muis over het statusicoon om de exportgeschiedenis van de order te zien.</b></p>
</li>
</ul>  ',
    'Status' => 'Kolom "Shiptimize Status / Actie"',
    'statusdescription' => 'In het bestellingen overzicht voegt de plugin een extra kolom toe genaamd ‘Shiptimize Status / Actie’. In deze kolom wordt een status per order weergeven.',
    'notexporteddescription' => 'Bestelling niet geëxporteerd', 
    'successdescription' => 'Bestelling succesvol geëxporteerd', 
    'exporterrordescription' => 'Bestelling werd geëxporteerd met fouten',
    'notprinteddescription' => 'Nog geen label',
    'printsuccesseddescription' => 'Verzendlabel succesvol gegeneerd',
    'printerrordescription' => 'Verzendlabel aanvraag leverde fouten op',
    'hidenotfree' => 'Als er minstens één verzendmethode beschikbaar is met kostprijs 0, verberg dan elke verzendmethode met kostprijs > 0. Zo hou je enkel gratis verzendmethodes over in de check-out. ',
    'hidenotfreetitle' => 'Verberg verzendmethodes',
    'useapititle' => 'Problemen met orderstatus updates?',
    'usewpapi' => "WordPress-API gebruiken voor tracking updates", 
    'useapihelpinactive' => "<p>Wanneer je de shop configuratie zo hebt ingesteld dat orderstatussen op een bepaald moment (bij import, label aanmaken, en/of aflevering) automatisch geupdate moeten worden, maar je ziet 'NOT FOUND' resultaten in de tracking updates voor zendingen in je Shiptimize account, dan zou de plugin als alternatief orderstatus updates via de WordPress API kunnen bijwerken.</p>
<p> Echter, de WordPress API lijkt te zijn uitgeschakeld in je shopomgeving. 
<br/>Neem contact op met je webdeveloper om de WordPress API in te schakelen en ga opnieuw naar dit scherm voor instructies.%s</p>
    ", 
    'useapihelp' => '<p>Wanneer je de shop configuratie zo hebt ingesteld dat orderstatussen op een bepaald moment (bij import, label aanmaken, en/of aflevering) automatisch geupdate moeten worden, maar je ziet "NOT FOUND" resultaten in de tracking updates voor zendingen in je Shiptimize account, neem dan de volgende stappen:
    <li>Activeer WordPress-API gebruiken voor tracking updates hieronder. %s </li>
    <li>Ga naar je Shiptimize account om nieuwe sleutels aan te maken via "Instellingen" > "Integraties" > "Key beheer" en schakel de sleutels in.  </li>
    <li>Plak deze nieuwe sleutels in het Shiptimize Credentials veld in de Shiptimize Instellingen hier in WordPress en klik op de "Wijzigingen opslaan" knop.</li>
</ol>',
'hideifclasspresent' => 'Als ten minste één item in de winkelwagen van deze klassen bevat, wordt deze methode niet weergegeven',
    'exportvirtualtitle' => 'Virtuele producten & Virtuele bestellingen',
    'exportvirtualorders' => 'Exporteer orders welke enkel virtuele producten bevatten',
    'exportvirtualproducts' => 'Voeg naast fysieke producten ook virtuele producten toe bij exporteren van een order',
    'mapfieldmandatory' => 'verplicht. Geef een waarde op.',
    'multiorderlabelwarn' => 'Gebruik de applicatie als u meer dan één label tegelijk wilt afdrukken',

    "Monday" => "Maandag",
    "Tuesday" => "Dinsdag",
    "Wednesday" => "Woensdag",
    "Thursday" => "Donderdag",
    "Friday" => "Vrijdag",
    "Saturday" => "Zaterdag",
    "Sunday" => "Zondag",

    'Map' => 'Kaart',
    'List' => 'Lijst',

    "The" => "De ",
    "Closest" => " dichtstbijzijnde punten bij de opgegeven locatie:",
    "Distance" => "Afstand",
    'Meter' => 'Meter',
    'Could not geolocate your address, please confirm that the address is correct' => "Kon uw adres niet geolokaliseren, controleer of het adres correct is",
    'Please fill in all required address fields before selecting a pickup location' => "Vul alle verplichte adresvelden in voordat u een afhaalpunt selecteert",
    'Something went wrong while searching for pickup points. Please verify your address or try again.' => 'Er is iets misgegaan bij het zoeken naar afhaalpunten. Controleer uw adres of probeer het opnieuw.',
    'No pickup points found for the provided address.' => 'Geen afhaalpunten gevonden voor het opgegeven adres.',


    'Selected' => 'Geselecteerd',
    'shiptimizesettings' => 'Shiptimize-instellingen',
    'menu_settings' => 'Shiptimize-instellingen',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'away' => 'verderop',
    'Close' => 'Sluiten',
    'Closed' => 'Gesloten',
    'Collapse the list' => 'Lijst inklappen',
    'Unselect this pickup point?' => 'Dit afhaalpunt deselecteren?',
    'Drop a pin' => 'Speld plaatsen',
    'Show more of the list' => 'Meer van de lijst tonen',
    'Hide hours' => 'Openingstijden verbergen',
    'Keep it' => 'Behouden',
    'min walk' => 'min lopen',
    'Select a pickup point' => 'Kies een afhaalpunt',
    'of' => 'van',
    'Open weekend' => 'Open in het weekend',
    'pickup points' => 'afhaalpunten',
    'Tap the map to search that spot' => 'Tik op de kaart om daar te zoeken',
    'Recently used' => 'Recent gebruikt',
    'search or move the map to refine' => 'zoek of verplaats de kaart om te verfijnen',
    'Remove' => 'Verwijderen',
    'Searching…' => 'Zoeken…',
    'Show hours' => 'Openingstijden tonen',
    'Show the full list' => 'Volledige lijst tonen',
    'Try again' => 'Opnieuw proberen',
    'Type' => 'Type',
    'Unselect' => 'Deselecteren',
    'Updating…' => 'Bijwerken…',
    'Use' => 'Gebruiken',
    'Use my location' => 'Mijn locatie gebruiken',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Loading pickup points...' => 'Afhaalpunten laden...',
    'Displaying' => 'Weergeven',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',
    'Point type' => 'Type afhaalpunt',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'closestbadge' => 'Dichtstbij',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Confirm selection' => 'Selectie bevestigen',
    'Location access is blocked. Allow it in your browser, or type a postcode above.' => 'Locatietoegang is geblokkeerd. Sta dit toe in uw browser of typ hierboven een postcode.',
    'Getting your location took too long. Try again, or type a postcode above.' => 'Het ophalen van uw locatie duurde te lang. Probeer het opnieuw of typ hierboven een postcode.',
    'We could not get your location. Type a postcode above instead.' => 'We konden uw locatie niet bepalen. Typ hierboven een postcode.',
    'Your browser cannot share your location on this page. Type a postcode above instead.' => 'Uw browser kan uw locatie op deze pagina niet delen. Typ hierboven een postcode.',
    'Your location' => 'Uw locatie',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',
    'Pickup point' => 'Afhaalpunt',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Drag to search somewhere else' => 'Sleep om ergens anders te zoeken',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',

    // Google Maps option (settings page).
    'Google Maps' => 'Google Maps',
    'Google Maps API key' => 'Google Maps API-sleutel',
    'Your own Google Maps key, restricted to your shop\'s website. With it the pickup map uses Google for the map, address search and suggestions, walking times and routes, and Street View; the shopper\'s address is sent to Google, anything your key does not allow falls back to the free map, and Google bills your Google account.' => 'Uw eigen Google Maps-sleutel, beperkt tot de website van uw winkel. Hiermee gebruikt de kaart met afhaalpunten Google voor de kaart, het zoeken en voorstellen van adressen, looptijden en looproutes, en Street View; het adres van de klant wordt naar Google gestuurd, alles wat uw sleutel niet toestaat valt terug op de gratis kaart, en Google brengt de kosten in rekening bij uw Google-account.',
    'Server key for address checks' => 'Serversleutel voor adrescontroles',
    'A second Google key, restricted to the Address Validation API, used only by your shop\'s server to check addresses and never sent to the shopper\'s browser.' => 'Een tweede Google-sleutel, beperkt tot de Address Validation API, die alleen de server van uw winkel gebruikt om adressen te controleren en die nooit naar de browser van de klant gaat.',
    'Map ID' => 'Kaart-ID',
    'Optional Map ID from your Google Cloud console, which lets the Google map use Google\'s newer markers; leave it empty to keep the current markers.' => 'Optionele kaart-ID uit uw Google Cloud-console, waarmee de Google-kaart de nieuwere markeringen van Google gebruikt; laat dit veld leeg om de huidige markeringen te houden.',
    'Map type' => 'Kaarttype',
    'Satellite' => 'Satelliet',
    'Terrain' => 'Terrein',
    'Map style' => 'Kaartstijl',
    'Standard' => 'Standaard',
    'Silver' => 'Zilver',
    'Retro' => 'Retro',
    'Night' => 'Nacht',
    'Saved' => 'Opgeslagen',
    'Remove the saved server key' => 'De opgeslagen serversleutel verwijderen',
    'A Google key can contain only letters, digits, "-" and "_" (10 to 100 characters).' => 'Een Google-sleutel mag alleen letters, cijfers, "-" en "_" bevatten (10 tot 100 tekens).',
    'A Map ID can contain only letters, digits, "-" and "_" (up to 64 characters).' => 'Een kaart-ID mag alleen letters, cijfers, "-" en "_" bevatten (maximaal 64 tekens).',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',
    'Street View' => 'Street View',
    'Close Street View' => 'Street View sluiten',
    'Walking route' => 'Looproute',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',
    'Directions' => 'Route',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',
    'Labels' => 'Namen',
    'Colours' => 'Kleuren',
    'Clean' => 'Rustig',
    // Pickup map logging switch (map logging AC-005).
    'Pickup map logging' => 'Logboek van de afhaalpuntkaart',
    'Log how shoppers use the pickup map' => 'Leg vast hoe klanten de afhaalpuntkaart gebruiken',
    'The log records the actions in the pickup map (for example open, search, filter, a change of the map look, Street View and routes) and the IDs of the pickup points that the shopper looks at and selects. It does not record an address, typed text, the location of the shopper or who the shopper is.' => 'Het logboek legt de acties in de afhaalpuntkaart vast (bijvoorbeeld openen, zoeken, filteren, een andere kaartweergave, Street View en routes) en de ID\'s van de afhaalpunten die de klant bekijkt en kiest. Het legt geen adres, getypte tekst, locatie van de klant of identiteit van de klant vast.',
    'Logging is off until you switch it on.' => 'Het logboek staat uit tot u het aanzet.',
    'Your shop always sends us which pickup methods it has and which of them are on, also when logging is off. These are shop settings, not shopper data.' => 'Uw winkel stuurt ons altijd welke afhaalmethoden hij heeft en welke daarvan aan staan, ook als het logboek uit staat. Dit zijn winkelinstellingen, geen klantgegevens.',
    'Your shop sends the log to us usually once a day and deletes its own copy after at most %d days. We keep each map session for 90 days and the monthly totals for 5 years.' => 'Uw winkel stuurt het logboek meestal één keer per dag naar ons en verwijdert de eigen kopie na maximaal %d dagen. Wij bewaren elke kaartsessie 90 dagen en de maandtotalen 5 jaar.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Enter a postcode to find nearby pickup points.' => 'Voer een postcode in om afhaalpunten in de buurt te vinden.',
    'We couldn\'t locate this postcode. Check it or choose a location on the map.' => 'We konden deze postcode niet vinden. Controleer deze of kies een locatie op de kaart.',
    'Showing an approximate location. Adjust the pin to search closer to you.' => 'Er wordt een geschatte locatie getoond. Verplaats de speld om dichter bij u te zoeken.',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'We konden uw adres niet automatisch lezen. Typ hierboven een postcode of plaats en druk op zoeken om afhaalpunten in de buurt te vinden.',
);
