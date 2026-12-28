<?php
/** Assemble le rapport. Usage : php rapport.php <dossier> */

require __DIR__ . '/commun.php';
$D  = $argv[1];
$lire = function ( $f ) use ( $D ) {
	return is_file( "$D/$f" ) ? file_get_contents( "$D/$f" ) : "_($f : étape non aboutie, voir le run.)_\n\n";
};
$md = "# Campagne fictive de dépôts\n\nRun " . getenv( 'GITHUB_RUN_ID' ) . ', version ' . getenv( 'NA_VERSION_PLUGIN' ) . ', ' . gmdate( 'Y-m-d H:i' ) . " UTC.\n\n";
$md .= "WordPress jetable dans la machine de GitHub : MariaDB, cinq processus PHP (8.3, Imagick), « max_execution_time » 120 s, 64 Mo par envoi, mémoire 256 Mo, protection anti-robot suspendue, faux sDrive, sites extérieurs bloqués.\n\n";

$a   = json_decode( (string) @file_get_contents( "$D/anomalies.json" ), true );
$md .= "## Les écarts relevés\n\n";
if ( is_array( $a ) && ! $a ) {
	$md .= "Aucun écart entre l’attendu et le constaté.\n\n";
}
foreach ( (array) $a as $famille => $cas ) {
	$md .= '### ' . $famille . ' (' . count( $cas ) . ")\n\n";
	foreach ( array_slice( $cas, 0, 8 ) as $c ) {
		$md .= '- ' . na_ws( $c ) . "\n";
	}
	$md .= count( $cas ) > 8 ? '- … ' . ( count( $cas ) - 8 ) . " autres (anomalies.json).\n\n" : "\n";
}
$md .= "Pour reproduire un écart : « notice N » est la notice N de « plan.json » (tous ses champs, figures et textes), déposée par « .github/essais/campagne/deposer.php » ; son adresse est resp.cN@example.invalid.\n\n";
$md .= $lire( 'verification.md' ) . $lire( 'file.md' ) . $lire( 'fascicule-3.1.md' ) . $lire( 'fascicule-3.2.md' ) . $lire( 'export.md' ) . $lire( 'systeme.md' );
file_put_contents( "$D/rendu/rapport.md", $md );
foreach ( array( 'plan.json', 'envois.jsonl', 'anomalies.json', 'chiffres.json' ) as $f ) {
	if ( is_file( "$D/$f" ) ) {
		copy( "$D/$f", "$D/rendu/$f" );
	}
}
