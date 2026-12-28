<?php
/**
 * Fabrique le fascicule de chaque rubrique comme la rédaction : connectée,
 * par le lien de la liste des notices, sous la limite de temps du serveur.
 * Si le web n'y arrive pas, il se fabrique en ligne de commande (fascicule-cli.php).
 *
 * Usage : php fascicule.php <adresse du site> <dossier> <version>
 */

require __DIR__ . '/commun.php';
list( , $site, $dossier, $version ) = $argv;
$plan   = json_decode( file_get_contents( $dossier . '/plan.json' ), true );
$sortie = $dossier . '/rendu/fascicules-' . $version;
@mkdir( $sortie, 0777, true );
$pot = tempnam( '/tmp', 'pot' );
function http( $url, $post = null ) {
	global $pot;
	$c = curl_init( $url );
	curl_setopt_array( $c, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $pot, CURLOPT_COOKIEFILE => $pot,
		CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 900, CURLOPT_COOKIE => 'wordpress_test_cookie=WP%20Cookie%20check' ) );
	if ( $post ) {
		curl_setopt( $c, CURLOPT_POSTFIELDS, http_build_query( $post ) );
	}
	$r = curl_exec( $c );
	return array( (string) $r, curl_getinfo( $c, CURLINFO_HTTP_CODE ), round( curl_getinfo( $c, CURLINFO_TOTAL_TIME ), 1 ) );
}
http( $site . '/wp-login.php', array( 'log' => 'essai', 'pwd' => 'essai-jetable', 'testcookie' => 1 ) );
list( $liste, $code, $duree ) = http( $site . '/wp-admin/edit.php?post_type=na_notice' );
$resultat = array( 'liste_admin' => array( 'code' => $code, 'duree' => $duree, 'octets' => strlen( $liste ) ), 'fascicules' => array() );
preg_match_all( '/href="([^"]*action=na_fascicule[^"]*)"/', $liste, $m );
foreach ( array_unique( $m[1] ) as $lien ) {
	$lien = html_entity_decode( $lien );
	if ( 0 !== strpos( $lien, 'http' ) ) {
		$lien = $site . '/wp-admin/' . ltrim( $lien, '/' );
	}
	parse_str( (string) parse_url( $lien, PHP_URL_QUERY ), $q );
	list( $corps, $code, $duree ) = http( $lien );
	$ok  = 200 === $code && 'PK' === substr( $corps, 0, 2 );
	$nom = sprintf( '%02d-fascicule.docx', 1 + (int) array_search( $q['rubrique'], $plan['rubriques'], true ) );
	if ( $ok ) {
		file_put_contents( $sortie . '/' . $nom, $corps );
	}
	$resultat['fascicules'][ $q['rubrique'] ] = array( 'code' => $code, 'duree' => $duree, 'octets' => strlen( $corps ), 'ok' => $ok, 'fichier' => $ok ? $nom : '',
		'extrait' => $ok ? '' : na_ws( mb_substr( strip_tags( $corps ), 0, 400 ) ) );
	echo $q['rubrique'], ' : HTTP ', $code, ' en ', $duree, ' s, ', strlen( $corps ), " octets\n";
}
file_put_contents( $dossier . '/fascicules-' . $version . '.json', json_encode( $resultat, JSON_UNESCAPED_UNICODE ) );
echo count( $resultat['fascicules'] ), " fascicules demandés par le web.\n";
