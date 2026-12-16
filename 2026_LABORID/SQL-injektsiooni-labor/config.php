<?php
/* =====================================================================
   config.php — andmebaasiühendus
   SQL-süstimise labor (AINULT laborikeskkonnas!)
   ===================================================================== */

/* ---------------------------------------------------------------------
   PHP 8.1+ ÜHILDUVUS — OLULINE labori toimimiseks!
   ---------------------------------------------------------------------
   Alates PHP 8.1-st viskab mysqli vigase päringu korral ERANDI
   (mysqli_sql_exception) ega tagasta enam lihtsalt false't. Labori lehed
   (toode.php, otsing.php, login.php) toetuvad aga vanale käitumisele, kus
   vea korral saab selle kätte funktsiooniga mysqli_error(). Ilma selle
   reata katkeks veapõhine (error-based) süstimine fataalse PHP-veaga ja
   õppija ei näeks lehe enda punast veakasti. Lülitame erandid välja ->
   taastame vana käitumise. Nii töötab labor PHP 7.2 ... 8.3+ peal.
   (NB: päris rakenduses JÄTA mysqli_report sisse ja püüa erandeid kinni.)
   --------------------------------------------------------------------- */
mysqli_report(MYSQLI_REPORT_OFF);

// Andmebaasi ühenduse parameetrid.
// Loeme need keskkonnamuutujatest, kui need on seatud (Docker), muidu
// kasutame vaikeväärtusi (otse Ubuntu/Debiani serveris = localhost).
$DB_HOST = getenv('DB_HOST') ?: 'localhost';
$DB_USER = getenv('DB_USER') ?: 'veebipood';
$DB_PASS = getenv('DB_PASS') ?: 'veebipood';
$DB_NAME = getenv('DB_NAME') ?: 'pood';

// Loome ühenduse MySQLi-ga (MySQL Improved laiend)
$conn = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

// Kontrollime ühendust
if (!$conn) {
    die('Andmebaasiühendus ebaõnnestus: ' . mysqli_connect_error());
}

// Määrame märgistiku (utf8mb4 = täielik UTF-8 tugi, sh täpitähed)
mysqli_set_charset($conn, 'utf8mb4');
