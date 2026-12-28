<?php
/**
 * Les fascicules que le web n'a pas rendus, fabriqués en ligne de commande,
 * sans limite de temps, puis le contrôle de tous : chaque notice de la
 * rubrique y est-elle ? Par « wp eval-file ». NA_DOSSIER, NA_VERSION.
 */

require __DIR__ . '/commun.php';
ini_set( 'memory_limit', '-1' );
$dossier = getenv( 'NA_DOSSIER' );
$version = getenv( 'NA_VERSION' );
$plan    = json_decode( file_get_contents( $dossier . '/plan.json' ), true );
$sortie  = $dossier . '/rendu/fascicules-' . $version;
@mkdir( $sortie, 0777, true );
$json    = json_decode( (string) @file_get_contents( $dossier . '/fascicules-' . $version . '.json' ), true );
$plugin  = $GLOBALS['notice_archeomed_plugin'];
$appel   = function ( $methode, $args ) use ( $plugin ) {
	$m = new ReflectionMethod( $plugin, $methode );
	$m->setAccessible( true );
	return $m->invokeArgs( $plugin, $args );
};
$file = new ReflectionMethod( $plugin, 'file' );
$file->setAccessible( true );
$lignes = array();
foreach ( $plan['rubriques'] as $i => $rubrique ) {
	$ids  = $file->invoke( $plugin )->notices_de_la_rubrique( $rubrique );
	$nom  = sprintf( '%02d-fascicule.docx', $i + 1 );
	$web  = isset( $json['fascicules'][ $rubrique ] ) ? $json['fascicules'][ $rubrique ] : null;
	$dit  = $web ? ( 'HTTP ' . $web['code'] . ' en ' . $web['duree'] . ' s' . ( $web['ok'] ? '' : ' (échec : ' . mb_substr( $web['extrait'], 0, 150 ) . ')' ) ) : 'pas de lien';
	$cli  = '';
	if ( ! $web || ! $web['ok'] ) {
		$debut  = microtime( true );
		$erreur = '';
		$d      = $appel( 'donnees_des_notices', array( $ids ) );
		$args   = array( $rubrique, $d, &$erreur );
		$chemin = $appel( 'fabriquer_le_fascicule', $args );
		$cli    = round( microtime( true ) - $debut, 1 ) . ' s';
		if ( $chemin ) {
			copy( $chemin, $sortie . '/' . $nom );
			unlink( $chemin );
		} else {
			$cli .= ' — ' . $erreur;
		}
		$cli .= ', pic mémoire ' . round( memory_get_peak_usage( true ) / 1048576 ) . ' Mo';
	}
	$octets = 0;
	$trouvees = 0;
	$images = 0;
	$manque = array();
	if ( is_file( $sortie . '/' . $nom ) ) {
		$octets = filesize( $sortie . '/' . $nom );
		$zip    = new ZipArchive();
		$zip->open( $sortie . '/' . $nom );
		$xml = (string) $zip->getFromName( 'word/document.xml' );
		$zip->close();
		$images = substr_count( $xml, '<wp:docPr ' );
		$texte  = na_ws( html_entity_decode( strip_tags( str_replace( '</w:p>', "\n", $xml ) ), ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
		foreach ( $ids as $id ) {
			$d = get_post_meta( $id, '_na_donnees', true );
			if ( false !== mb_strpos( $texte, na_ws( $d['lieu_dit'] ) ) || preg_match( '/' . preg_quote( substr( $d['lieu_dit'], -7 ), '/' ) . '/u', $texte ) ) {
				++$trouvees;
			} else {
				$manque[] = $d['resp_email'];
			}
		}
		$mal = false === @simplexml_load_string( $xml ) ? ' XML MAL FORMÉ' : '';
	}
	$lignes[] = array( $rubrique, count( $ids ), $trouvees . ( $manque ? ' (manquent : ' . implode( ', ', array_slice( $manque, 0, 3 ) ) . ')' : '' ), $images, round( $octets / 1024 ) . ' Ko' . ( isset( $mal ) ? $mal : '' ), $dit, $cli );
}
$md = '## Le fascicule en Métopes ' . $version . "\n\n";
if ( isset( $json['liste_admin'] ) ) {
	$md .= 'Liste des notices dans l’administration : HTTP ' . $json['liste_admin']['code'] . ' en ' . $json['liste_admin']['duree'] . " s.\n\n";
}
$md .= na_tableau( array( 'rubrique', 'notices', 'retrouvées', 'images', 'taille', 'par le web (120 s au plus)', 'en ligne de commande' ), $lignes );
file_put_contents( $dossier . '/fascicule-' . $version . '.md', $md );
echo $md;
