<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
return array(

    'shiptimizecolumntitle' => 'Status / Handling',
    'automaticexport' => 'Automatisk Eksport',
    'Export' => 'Eksportere',
    'Status' => 'Status',
    'automaticexportdescription' => 'Send ordrer til Shiptimize når status matcher',
    'A new token will be automatically requested when this one expires' => 'Et nyt token vil blive <b>automatisk anmodet</b>, når dette udløber',
    "api sent status" => "api sendt status",
    "api sent trackingId:" => "api sendt trackingId:",
    'Carriers Available In your contract' => 'Transportører tilgængelige i din kontrakt',
    'Has Pickup' => 'Har Afhentning',
    'Click' => 'Klik',
    'Map' => 'Kort',
    'Selected' => 'Udvalgt',
    'List' => 'Liste',
    'Choose Pickup Location' => 'Vælg Afhentningssted',
    'geolocationfailed' => 'Kunne ikke få breddegrad, længdegrad for adressen',
    'Credentials' => 'Legitimationsoplysninger',
    "Different carrier selected by the api" => "Forskellig transportør valgt af api'en",
    "Don't forget to set the appropriate cost for each carrier if you don't have free shipping for all orders" => "Glem ikke at angive den passende pris for hver transportør, hvis du ikke har gratis fragt for alle ordrer",
    "Error on Export" => "Fejl ved Eksport",
    "Exported" => 'Eksporteret',
    'Export Preset Orders' => 'Eksporter Forudindstillede Ordrer till Shiptimize',
    'Export Preset Orders to' => 'Eksporter Ordrer til Shiptimize',
    'Export to' => 'Eksporter til Shiptimize',
    'expires at' => 'Udløber den',
    'Invalid Credentials' => 'Ugyldige Legitimationsoplysninger',
    'If a google key is provided the map served will be a google map else an openmap will be shown' => "Hvis en Google-nøgle angives, vil det kort, der serveres i kassen for at tilbyde Servicepoint-placeringer, være et Google-kort i stedet for et standard OpenMap. Sørg for at aktivere <a href='%s'>Geokodning</a>",
    'if not opened' => 'hvis ikke åbnet',
    'No pickup points returned by the carrier for this address' => 'Ingen afhentningspunkter returneret af transportøren for denne adresse',
    'Not Exported' => 'Ikke Eksporteret',
    'Pickup Point' => 'Afhentningssted',
    'Private Key' => 'Privat Nøgle',
    'Public Key' => 'Offentlig Nøgle',
    'maptitle' => 'Vælg et Afhentningssted',
    'Select' => 'Vælg',
    'Selected Pickup' => 'Valgt Afhentning',
    'shipping zones' => 'fragtzoner',
    'Sent %d orders. <br/>Exported: %d <br/> With Errors: %d' => 'Sendt %d ordrer. <br/>Eksporteret: %d <br/> Med Fejl: %d',
    "Unknown status of id" => 'Ukendt status for id',
    "You can add them to" => "Du kan tilføje dem til",
    'When you click "Export All" in the orders view, export all orders not exported successfully, with status' => 'Når du klikker på "Eksporter Forudindstillede Ordrer" i ordreoversigten, eksporteres alle ordrer, der ikke er eksporteret succesfuldt, med status',
    'Service level' => 'Service Niveau',
    'printlabel' => 'Udskriv label',
    'printlabeltitle' => 'Udskriv label',
    'order'  => 'Ordre',
    'label'  => 'Mærkat',
    'requestinglabel' => 'Anmoder om mærkat',
    'labelclick' => 'klik % for at få din mærkat, hvis et nyt vindue ikke åbnede',
    'labelprinted' => 'Label Udskrevet',
    'labeltermsintro' => "<p>Du kan udskrive labels manuelt eller automatisk ved at eksportere dem til Shiptimize, men du kan også udskrive labels direkte fra Woocommerce.</p><p>Hvis du ønsker at udskrive labels direkte fra Woocommerce, skal du kontrollere, at du har læst disse vilkår under \"udskriv label\" i fanen \"indstillinger\".</p><p>For at udskrive en label fra ordrelisten skal du klikke på \"udskriv label\"-knappen.</p>",
    'labelterms' => "Så snart du klikker på 'udskriv etiket'-knappen, sker følgende:
    <ol class=\"Shiptimize-list\">
    <li>Ordren eksporteres til Shiptimize, og ordredetaljerne sendes til transportøren, så hvis indsendelsen er vellykket, kan vi sende en forsendelsesmærkat tilbage til shoppingplatformen.</li>
    <li>Du kan angive labelformatet i Shiptimize-appen \"Indstillinger\" > \"Udskrivning\" > \"Udskriv etiketformat\"</li>
    <li>Hvis ordren ikke kan eksporteres, returneres en fejlmeddelelse med yderligere oplysninger om, hvorfor eksporten mislykkedes.</li>
    <li>Hvis ordren tidligere blev eksporteret, men ingen etiket er forbundet med den, genudsendes ordredataene. Eventuelle ændringer i adressen opdateres.</li>
    <li>Hvis din <i>kunde vælger en af ​​Shiptimize-transportørerne ved kassen</i>, vil transportøren og de muligheder, du har angivet for den i woocommerce, <i>givet at de er gyldige for forsendelsen</i>, blive tildelt forsendelsen</li>
    <li>Hvis der ikke er tilknyttet nogen Shiptimize-transportør til ordren, <i>vælges transportøren og indstillingerne i Shiptimize forsendelsesportalen under \"Indstillinger\" > \"Standardindstillinger\" > \"Standardtransportør\" automatisk.</i></li>
    <li>Hvis du ikke har valgt en transportør i \"Standard Transportør\". Den <i>først tilgængelige transportør
    <li>Hvis du ikke har valgt en transportør i \"Standard Transportør\". Den <i>først tilgængelige transportør, der sender til den angivne destination</i>, vælges automatisk.</li>
    <li><b>Hvis du laver en fejl, kan du kontakte Shiptimize gennem supportafsnittet på hjemmesiden, og vi vil hjælpe dig. Tid er afgørende, bekræft venligst, om label er korrekt, efter at du har modtaget den.</b></li>
    </ol>",
    'labelbuttondescription' => 'For at udløse udskrivning af en label skal du i ordrelisten klikke på labelknappen',
    'labelagree' => 'Jeg har læst hjælpesektionen i hjælpetabellen, og jeg forstår, hvordan labels udskrives fra woocommerce.',
    'labellocked' => 'Udskrivning af label deaktiveret. Gå til Shiptimize-indstillingerne og kontroller, om du forstår, hvordan udskrivning af label fungerer',
    'labelbulkprintitle' => 'Stor udskrivning af label',
    'labelbulkprint' => 'Hvis du vil udskrive labels til mere end én ordre ad gangen. I ordrelisten:
    <ol class="Shiptimize-list">
    <li>vælg de ordrer, du vil udskrive en label til </li>
    <li>Vælg Shiptimize: udskriv label, fra handlingsrullelisten</li>
    <li>Klik på "anvend"</li>
    </ol>',
    'pickupbehaviour' => 'Valg af Afhentningspunkt er',
    'pickuppointbehavior0' => 'Valgfrit',
    'pickuppointbehavior1' => 'Obligatorisk',
    'pickuppointbehavior2' => 'Deaktiveret',
    'mandatorypointmsg' => "Vælg venligst et Afhentningssted eller vælg en anden forsendelsesmetode",
//  WOO SPECIFIC STUFF
    'setcredentials' =>  'ugyldige nøgler! Bekræft i Shiptimize-indstillingerne, om du har kopieret dem korrekt',
    'pickuppointsoptions' => "Afhentningssteder",
    'pickuppointsdisable' => "Vis ikke denne mulighed for dine kunder, inkludér ikke knappen eller kortet ved kassen",
    'yes'=>'ja',
    'no'=>'nej',
    'service_level'=>'Service Niveau',
    'cashservice' => 'Betaling ved levering',
    'sendinsured' => 'Forsikret',
    'extraoptions' => 'Ekstra Indstillinger',
    'settings' => 'Indstillinger',
    'help' => 'Hjælp',
    'exportdescription' => '<p>I Ordrelisten kan du eksportere ordrer ved:</p>
    <b>Eksporter Alle Ordrer</b><p>Vil kun eksportere ordrer, der ikke blev eksporteret, og har en af de statusser, du har konfigureret i <i>Eksporter alle</i> i indstillingerne.</p>
    <br/><b>Eksporter valgte ordrer</b> <p>Vil sende til appen enhver valgt ordre, uanset status. Dette giver dig mulighed for at geneksportere ordrer, hvis du sletter dem i appen.</p>',
    'statusdescription' => 'I ordrelisten kan du se ordre-eksportstatus. Hvis der opstår en fejl enten under eksport eller udskrivning af labelen, bliver statusikonet rødt.
    <p><b><i>Hold musen over statusikonet for at se eksporthistorikken for ordren</i></b></p><br/>Eksportstatusser er angivet nedenfor',
    'notexporteddescription' => 'Ordre ikke eksporteret',
    'successdescription' => 'Ordre eksporteret succesfuldt',
    'exporterrordescription' => 'Ordre blev eksporteret <u>med fejl</u>',
    'notprinteddescription' => 'Ingen etiket endnu',
    'printsuccesseddescription' => 'Label udskrevet succesfuldt',
    'printerrordescription' => 'Anmodning om label <u>returnerede fejl</u>',
    'useapititle' => 'Problemer med ordrestatusopdateringer?',
    'usewpapi' => "Brug WordPress API'en til at sende ordreopdateringer tilbage",
    'useapihelpinactive' => "<p>Når du har konfigureret ordrestatusser til automatisk at blive opdateret ved visse begivenheder (ved import, labeloprettelse og/eller levering), men du ser 'ikke fundet' resultater i sporingsopdateringerne for forsendelser i din Shiptimize-konto, kan plugin'en opdatere ordrestatusser automatisk via WordPress API'en som et alternativ.</p>
<p>Imidlertid synes WordPress API'en at være deaktiveret på din hjemmeside. Derfor har vi ingen alternativ til at opdatere ordrestatusser automatisk.
<br/>Kontakt venligst din webudvikler for at aktivere din WordPress API, og gå tilbage til denne skærm for at finde instruktioner. %s</p>
    ",
    'useapihelp' => 'Når du har konfigureret ordrestatusser til automatisk at blive opdateret ved visse begivenheder (ved import, labeloprettelse og/eller levering), men du ser "ikke fundet" resultater i sporingsopdateringerne for forsendelser i din Shiptimize-konto, skal du tage følgende skridt:
<ol>
    <li>Aktivér "Brug WordPress API til ordreopdateringer" nedenfor. %s </li>
    <li>Gå til din Shiptimize-konto for at oprette nye nøgler fra "Indstillinger" > "Integrationer" > "N
    <li>Gå til din Shiptimize-konto for at oprette nye nøgler fra "Indstillinger" > "Integrationer" > "Nøglehåndtering" og aktiver nøglerne.</li>
    <li>Indsæt disse nye nøgler i Shiptimize Legitimationsfeltet i Shiptimize-indstillingerne her i WordPress, og klik på "Gem ændringer"-knappen.</li>
</ol>',
//  Sub values..
    'extraoptions55' => '&nbsp;&nbsp;&nbsp;&nbsp;>',
    'extraoptions73' => '&nbsp;&nbsp;&nbsp;&nbsp;>',
    'streetname' => 'Gadenavn',
    'zipcode' => 'Postnummer',
    'city' => 'By',
    'province' => 'Provins',
    'country' => 'Land',
    'requestsent' => 'Vores team vender tilbage til dig snart.',
    'welcometitle' => 'Velkommen til Shiptimize & PakketMail',
    'welcomedescription' => 'Den Multi-carrier forsendelsessoftware, der sparer dig tid og penge!',
    'welcomeskip' => 'Spring dette over, jeg har allerede en konto!',
    'fiscal' => 'Fiskal',
    'start'  => "Lad os komme i gang",
    'stepback' => 'Gå Tilbage',
    'continue' => 'Fortsæt',
    'step1title'=>'Send hurtigere og bedre',
    'step1description'=>'med disse tre nøgleforbedringer af din forsendelsesproces',
    'feature1title' => 'Spar tid med automatisering',
    'feature1description' => 'Optimer dine leverancer ved at automatisere nogle af de mest tidskrævende dele af processen.
<br/><br/>Forsendelseslabels, Track&Trace e-mails,
Returetiketter, Forsendelsesstatus',
    'feature2title' => 'Aggregering gør dit liv nemmere',
    'feature2description' => 'Saml forskellige muligheder og muligheder i én enkel online platform.
<br/><br/>Flere transportører, Forsendelsesoptegnelser, 
Alle salgskanaler',
    'feature3title' => 'Få førsteklasses assistance',
    'feature3description' => 'Stol på vores førsteklasses kundeservice til at hjælpe dig med alle forsendelsesrelaterede spørgsmål.
<br/><br/>Online- og telefonsupport, Bro mellem din butik og transportørerne,
Forbedring af din kundeservice',
    'step2title' =>  'Dine Forsendelsesoplysninger',
    'step2description' => 'Hvorfor har vi brug for dette? For at betjene dig bedre og give dig de bedste muligheder.',
    'averageshipments' => 'Gennemsnitlige forsendelser pr. måned',
    'companyname' => 'Firmanavn',
    'contactperson' => 'Kontaktperson',
    'contactemail' => 'Kontakt e-mail',
    'contactphone' => 'Kontakt telefon',
    'origincountry' => 'Land Jeg sender fra',
    'contriesship' => 'Lande, jeg i øjeblikket sender til',
    'step3title' =>'Dine kontooplysninger er på vej!',
    'step3description' => 'Tak fordi du er med! Du vil modtage alle detaljerne via den angivne e-mail.',
    'finishsetup' => 'Afslut Opsætning',
    'shiptimizesettings' => 'Shiptimize Indstillinger',
    'menu_settings' => 'Shiptimize Indstillinger',
    'whopays' => 'Hvem betaler Shiptimize?',
    'you' => 'Du',
    'yourvendors' => 'Dine Leverandører',
    'whopaysdescription' => 'Hvis du betaler Shiptimize, vil enhver leverandør, der sender med Shiptimize, arve de takster, du definerer',
    'inheritadminrates' => 'Forsendelsesregler defineres af administrator',
    'errors' => 'Fejl',
    'exportvendorsbtn' => 'Eksportér Leverandørliste til Csv Fil',
    'defaultshipping' => 'Standard Forsendelsestype',
    'by_weight' => 'Forsendelse efter Vægt',
    'by_country' => 'Forsendelse efter Land',
    'provincesdescription' => 'erklær yderligere provinser',
    'hidenotfree' => 'Hvis mindst én forsendelsesmetode er tilgængelig med omkostninger 0, skjul enhver forsendelsesmetode med omkostninger > 0',
    'hidenotfreetitle' => 'Skjul Forsendelsesmetoder',
    'excludeclasses' => 'Hvis mindst én vare i kurven indeholder disse klasser, skal du ikke vise denne metode',
    'exportvirtualtitle' => 'Virtuelle produkter & Virtuelle ordrer',
    'exportvirtualorders' => 'Eksportér ordrer indeholdende kun virtuelle produkter',
    'exportvirtualproducts' => 'Ved eksport tilføj virtuelle produkter til ordrer',
    'mapfieldmandatory' => 'obligatorisk. Angiv venligst en værdi.',
    'multiorderlabelwarn' => 'Hvis du vil udskrive mere end én label ad gangen, skal du bruge applikationen',


    "Diferent carrier selected by the api" => "Forskellige bærere valgt af api'en",


    'Manage shipping rules, international shipments and more' => 'Administrer forsendelsesregler, internationale forsendelser og meget mere',
    "Search" => "Søge",

    "Monday" => "Mandag",
    "Tuesday" => "Tirsdag",
    "Wednesday" => "Onsdag",
    "Thursday" => "Torsdag",
    "Friday" => "Fredag",
    "Saturday" => "Lørdag",
    "Sunday" => "Søndag",

    'new_account' => "Hvis du ikke har en konto",
    'exportsectiontitle' => 'Eksporter til Shiptimize',
    'googlemapskey' => 'Google Maps-nøgle',
    'labelprintingtitle' => 'Udskrivning af etiketter',
    'labelprintdescription' => 'Aktivér udskrivning af etiketter i Woocommerce',
    'helpexporttitle' => 'Eksportordrer',
    'helpstatustitle' => 'Eksport- og udskrivningsstatus',
    'helplabelstitle' => 'Udskrivning af fragtlabels i Woocommerce',
    'hidenotfreeheadtitle' => 'Skjul forsendelsesmetoder',


    "Distance" => "Afstand",
    'The' => 'De ',
    "Closest" => ' nærmeste punkter til den givne placering:',
    'Meter' => 'Meter',
    'Could not geolocate your address, please confirm that the address is correct' => "Kunne ikke geolokalisere din adresse, bekræft venligst, at adressen er korrekt",
    'Displaying' => 'Displaying',
    'Click Here' => 'Klik her',

    'create_account_url' => 'https://www.shiptimize.me/quote/',
    'printlabelbulk' => 'Udskriv label med Shiptimize',
    'PostNL uses a custom format for Netherlands addresses which will cause export errors. Please disable PostNL to use' => 'PostNL bruger et brugerdefineret format til hollandske adresser, hvilket vil forårsage eksportfejl. Deaktiver venligst PostNL for at bruge',
    'connect2shiptimize' => 'Opret forbindelse til Shiptimize',
    'disconnectshiptimize' => 'Afbryd forbindelsen til Shiptimize',
    'You wish to fine-tune your shipments by defining rules to select the adequate Shiptimize product or add extra options? You wish to complete default values for international shipments to comply with customs documents?' => 'Ønsker du at finjustere dine forsendelser ved at definere regler for at vælge det rette Shiptimize-produkt eller tilføje ekstra muligheder? Ønsker du at udfylde standardværdier for internationale forsendelser, så de overholder tolddokumenter?',
    'Take a tour in the' => 'Tag en rundtur i',
    'plug-ins' => 'plugins',
    'platform of Shiptimize' => 'platform fra Shiptimize',
    'More information?' => 'Mere information?',
    'Download the tutorial' => 'Download vejledningen',
    'How to obtain your keys?' => 'Sådan får du dine nøgler?',
    'You already have your Shiptimize contract?' => 'Har du allerede din Shiptimize-kontrakt?',
    'Nothing more simple, just connect your Shiptimize account via ' => 'Intet er nemmere, forbind blot din Shiptimize-konto via ',
    'this link' => 'dette link',
    'to add new keys to your account' => 'for at tilføje nye nøgler til din konto',
    'You are not yet a Shiptimize customer?' => 'Er du ikke allerede Shiptimize-kunde?',
    'Discover our offer' => 'Se vores tilbud',
    'Shiptimizesettings' => 'Shiptimize-indstillinger',
    'Please fill in all required address fields before selecting a pickup location' => 'Udfyld venligst alle påkrævede adressefelter, før du vælger en afhentningslokation',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'away' => 'væk',
    'Close' => 'Luk',
    'Closed' => 'Lukket',
    'Collapse the list' => 'Skjul listen',
    'Unselect this pickup point?' => 'Fravælg dette afhentningssted?',
    'Drop a pin' => 'Placer en markør',
    'Show more of the list' => 'Vis mere af listen',
    'Hide hours' => 'Skjul åbningstider',
    'Keep it' => 'Behold',
    'min walk' => 'min gang',
    'Select a pickup point' => 'Vælg et afhentningssted',
    'Name' => 'Navn',
    'of' => 'af',
    'Open weekend' => 'Åbent i weekenden',
    'pickup points' => 'afhentningssteder',
    'Tap the map to search that spot' => 'Tryk på kortet for at søge der',
    'Recently used' => 'Senest brugt',
    'search or move the map to refine' => 'søg eller flyt kortet for at indsnævre',
    'Remove' => 'Fjern',
    'Searching…' => 'Søger…',
    'Show hours' => 'Vis åbningstider',
    'Show the full list' => 'Vis hele listen',
    'Try again' => 'Prøv igen',
    'Type' => 'Type',
    'Unselect' => 'Fravælg',
    'Updating…' => 'Opdaterer…',
    'Use' => 'Brug',
    'Use my location' => 'Brug min placering',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Loading pickup points...' => 'Indlæser afhentningssteder...',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',
    'Point type' => 'Type afhentningssted',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'closestbadge' => 'Nærmest',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Confirm selection' => 'Bekræft valg',
    'Location access is blocked. Allow it in your browser, or type a postcode above.' => 'Adgang til placering er blokeret. Tillad det i din browser, eller skriv et postnummer ovenfor.',
    'Getting your location took too long. Try again, or type a postcode above.' => 'Det tog for lang tid at finde din placering. Prøv igen, eller skriv et postnummer ovenfor.',
    'We could not get your location. Type a postcode above instead.' => 'Vi kunne ikke finde din placering. Skriv et postnummer ovenfor.',
    'Your browser cannot share your location on this page. Type a postcode above instead.' => 'Din browser kan ikke dele din placering på denne side. Skriv et postnummer ovenfor.',
    'Your location' => 'Din placering',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',
    'Pickup point' => 'Afhentningssted',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Drag to search somewhere else' => 'Træk for at søge et andet sted',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',

    // Google Maps option (settings page).
    'Google Maps' => 'Google Maps',
    'Google Maps API key' => 'Google Maps API-nøgle',
    'Your own Google Maps key, restricted to your shop\'s website. With it the pickup map uses Google for the map, address search and suggestions, walking times and routes, and Street View; the shopper\'s address is sent to Google, anything your key does not allow falls back to the free map, and Google bills your Google account.' => 'Din egen Google Maps-nøgle, begrænset til din butiks website. Med den bruger kortet over afhentningssteder Google til kortet, adressesøgning og adresseforslag, gåtider og gåruter samt Street View; kundens adresse sendes til Google, alt, hvad din nøgle ikke tillader, falder tilbage til det gratis kort, og Google fakturerer din Google-konto.',
    'Server key for address checks' => 'Servernøgle til adressekontrol',
    'A second Google key, restricted to the Address Validation API, used only by your shop\'s server to check addresses and never sent to the shopper\'s browser.' => 'En ekstra Google-nøgle, begrænset til Address Validation API, som kun din butiks server bruger til at kontrollere adresser, og som aldrig sendes til kundens browser.',
    'Map ID' => 'Kort-id',
    'Optional Map ID from your Google Cloud console, which lets the Google map use Google\'s newer markers; leave it empty to keep the current markers.' => 'Valgfrit kort-id fra din Google Cloud-konsol, som lader Google-kortet bruge Googles nyere markører; lad feltet være tomt for at beholde de nuværende markører.',
    'Map type' => 'Korttype',
    'Satellite' => 'Satellit',
    'Terrain' => 'Terræn',
    'Map style' => 'Kortstil',
    'Standard' => 'Standard',
    'Silver' => 'Sølv',
    'Retro' => 'Retro',
    'Night' => 'Nat',
    'Saved' => 'Gemt',
    'Remove the saved server key' => 'Fjern den gemte servernøgle',
    'A Google key can contain only letters, digits, "-" and "_" (10 to 100 characters).' => 'En Google-nøgle må kun indeholde bogstaver, cifre, "-" og "_" (10 til 100 tegn).',
    'A Map ID can contain only letters, digits, "-" and "_" (up to 64 characters).' => 'Et kort-id må kun indeholde bogstaver, cifre, "-" og "_" (op til 64 tegn).',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',
    'Street View' => 'Street View',
    'Close Street View' => 'Luk Street View',
    'Walking route' => 'Gårute',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',
    'Directions' => 'Rutevejledning',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',
    'Labels' => 'Navne',
    'Colours' => 'Farver',
    'Clean' => 'Enkel',
    // Pickup map logging switch (map logging AC-005).
    'Pickup map logging' => 'Log for kortet med afhentningssteder',
    'Log how shoppers use the pickup map' => 'Log, hvordan kunder bruger kortet med afhentningssteder',
    'The log records the actions in the pickup map (for example open, search, filter, a change of the map look, Street View and routes) and the IDs of the pickup points that the shopper looks at and selects. It does not record an address, typed text, the location of the shopper or who the shopper is.' => 'Loggen registrerer handlingerne i kortet med afhentningssteder (for eksempel åbne, søge, filtrere, skifte kortets udseende, Street View og ruter) og ID\'erne på de afhentningssteder, som kunden ser på og vælger. Den registrerer ikke en adresse, indtastet tekst, kundens placering eller hvem kunden er.',
    'Logging is off until you switch it on.' => 'Logningen er slået fra, indtil du slår den til.',
    'Your shop always sends us which pickup methods it has and which of them are on, also when logging is off. These are shop settings, not shopper data.' => 'Din butik sender altid, hvilke afhentningsmetoder den har, og hvilke af dem der er slået til, også når logningen er slået fra. Det er butikkens indstillinger, ikke kundedata.',
    'Your shop sends the log to us usually once a day and deletes its own copy after at most %d days. We keep each map session for 90 days and the monthly totals for 5 years.' => 'Din butik sender loggen til os normalt én gang om dagen og sletter sin egen kopi efter højst %d dage. Vi gemmer hver kortsession i 90 dage og de månedlige totaler i 5 år.',

    // Pickup map rebuild — strings the old map had no equivalent for.
    'Enter a postcode to find nearby pickup points.' => 'Indtast et postnummer for at finde afhentningssteder i nærheden.',
    'We couldn\'t locate this postcode. Check it or choose a location on the map.' => 'Vi kunne ikke finde dette postnummer. Tjek det, eller vælg en placering på kortet.',
    'Showing an approximate location. Adjust the pin to search closer to you.' => 'Viser en omtrentlig placering. Juster markøren for at søge tættere på dig.',
    'We couldn\'t read your address automatically. Type a postcode or city above and press search to find nearby pickup points.' => 'Vi kunne ikke læse din adresse automatisk. Skriv et postnummer eller en by ovenfor, og tryk på søg for at finde afhentningssteder i nærheden.',
);