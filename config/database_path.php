<?php
/**
 * Database path - OS-onafhankelijk.
 * Productie vs testbank wordt EXPLICIET gekozen via de
 * omgevingsvariabele ERP_ENV, niet via het besturingssysteem.
 *
 *   ERP_ENV niet gezet of "development" -> Development (testbank, veilige default lokaal)
 *   ERP_ENV = "production"              -> Live (productie)
 *
 * BELANGRIJK: op de echte productieserver MOET ERP_ENV expliciet
 * op "production" gezet worden. De default is bewust development,
 * zodat een vergeten instelling nooit per ongeluk op Live schrijft.
 *
 * Pad is relatief aan deze map, dus identiek op Windows en Linux.
 */
$env = strtolower((string)(getenv('ERP_ENV') ?: 'development'));

$db = ($env === 'production')
    ? 'MicrogreensERP_Live.sqlite'
    : 'MicrogreensERP_Development.sqlite';

return __DIR__ . '/../database/' . $db;