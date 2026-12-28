<?php
/**
 * L'extension d'essai de la campagne fictive : à poser dans « mu-plugins »
 * d'un WordPress jetable, jamais ailleurs.
 *
 * Aucun courriel ne part : « pre_wp_mail » répond à la place de WordPress,
 * note l'envoi dans un journal (une ligne JSON par courriel, sans le corps ni
 * les pièces jointes) et garde à part une copie du Word que la rédaction
 * aurait reçu, pour qu'on le vérifie.
 *
 * Les plafonds de toute la revue (dépôts et poids par heure) sont ceux du
 * plugin tant que « /tmp/na-plafonds-leves » n'existe pas : la campagne les
 * éprouve d'abord, puis les lève.
 */

add_filter( 'pre_wp_mail', function ( $court, $atts ) {
	$vers   = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
	$sujet  = (string) $atts['subject'];
	$pieces = array();
	foreach ( (array) $atts['attachments'] as $nom => $chemin ) {
		if ( ! is_string( $chemin ) || '' === $chemin ) {
			continue;
		}
		$pieces[] = array( 'nom' => is_string( $nom ) ? $nom : basename( $chemin ), 'octets' => is_file( $chemin ) ? filesize( $chemin ) : -1 );
		if ( false !== strpos( $vers, 'redaction@example.invalid' ) && preg_match( '/\.docx$/i', $chemin )
			&& preg_match( '/réf\. ([A-Z0-9]{6})/u', $sujet, $m ) && is_file( $chemin ) ) {
			@mkdir( '/tmp/na-docx' );
			@copy( $chemin, '/tmp/na-docx/' . $m[1] . '.docx' );
		}
	}
	file_put_contents( '/tmp/courriels.jsonl', wp_json_encode( array(
		'heure' => gmdate( 'c' ), 'vers' => $vers, 'objet' => $sujet, 'pieces' => $pieces,
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n", FILE_APPEND | LOCK_EX );
	return true;
}, PHP_INT_MAX, 2 );

if ( is_file( '/tmp/na-plafonds-leves' ) ) {
	add_filter( 'notice_archeomed_plafond_par_poste', function () {
		return 100000;
	} );
	add_filter( 'notice_archeomed_poids_par_heure', function () {
		return 100 * GB_IN_BYTES;
	} );
	add_filter( 'notice_archeomed_plafond_disque', function () {
		return 100 * GB_IN_BYTES;
	} );
	// Le plafond de cent dépôts par heure pour toute la revue n'a pas de
	// crochet : le compteur s'efface avant chaque envoi.
	add_action( 'init', function () {
		if ( isset( $_POST['notice_archeomed_envoi'] ) ) {
			global $wpdb;
			// Depuis la 3.129, les compteurs horaires sont des lignes
			// « na_compteur_<heure>_<nom> » de la table des options.
			// Sur sa seule clé : un effacement par motif parcourt une plage
			// de la table, et s'interbloquait avec les dépôts voisins.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s",
				'na_compteur_' . gmdate( 'YmdH' ) . '_na_envois_global' ) );
		}
	}, 0 );
}
