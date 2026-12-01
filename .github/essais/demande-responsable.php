<?php
/**
 * La demande au responsable d'opération, de bout en bout : ce qui se
 * prépare et se constate sur la base, à lancer par « wp eval-file » avant
 * et après demande-http.php, qui joue le responsable devant son navigateur.
 *
 * Préparer (NA_ETAPE=preparer) : la campagne close, un coordinateur pour
 * la rubrique d'une notice envoyée écrit à son responsable. Le courriel
 * part par la file ; son lien, le message et ce que le responsable
 * répondra sont écrits dans NA_INSTANTANE, avec la notice telle qu'elle
 * était.
 *
 * Vérifier (NA_ETAPE=verifier) : la notice corrigée en place, non déposée
 * une seconde fois ; une version de plus ; l'état « corrigée » ; la
 * correction et la réponse au journal, au nom du responsable ; le courriel
 * au coordinateur parti par la file, sans pièce jointe, et la file vide.
 *
 * Variables : NA_ETAPE, NA_INSTANTANE, NA_COURRIELS (une ligne JSON par
 * courriel, posée avant le bouchon : destinataires, objet, corps, pièces
 * jointes).
 */

require_once ABSPATH . 'wp-admin/includes/user.php';

$R          = 'Notice_Archeomed_Relecture';
$D          = 'Notice_Archeomed_Demande';
$etape      = (string) getenv( 'NA_ETAPE' );
$instantane = (string) getenv( 'NA_INSTANTANE' );
$journal    = (string) getenv( 'NA_COURRIELS' );
$echecs     = array();

$courriels = function () use ( $journal ) {
	$lus = array();
	foreach ( is_file( $journal ) ? file( $journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $ligne ) {
		$c = json_decode( $ligne, true );
		if ( is_array( $c ) ) {
			$lus[] = $c;
		}
	}
	return $lus;
};
$vers = function ( $c, $adresse ) {
	return false !== strpos( implode( ',', (array) $c['to'] ), $adresse );
};
// La file vidée par la tâche même que le planificateur appelle. Une visite
// du site a pu la lancer de son côté, et tenir son verrou un instant : on
// repasse plutôt que de conclure trop tôt.
$vider_la_file = function () use ( $D ) {
	for ( $tour = 0; $tour < 15 && $D::en_attente() > 0; $tour++ ) {
		wp_clear_scheduled_hook( $D::HOOK );
		$D::en_tache();
		if ( $D::en_attente() > 0 ) {
			sleep( 1 );
		}
	}
	return $D::en_attente();
};
$tous = function () {
	return count( get_posts( array( 'post_type' => Notice_Archeomed_File::CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
};

if ( 'preparer' === $etape ) {
	$R::assurer_les_roles();
	$plugin = $R::plugin();
	// Une notice envoyée, dans un état où l'on écrit à son responsable,
	// que personne ne tient ouverte.
	$id   = 0;
	$rang = false;
	foreach ( get_posts( array( 'post_type' => Notice_Archeomed_File::CPT, 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids',
		'orderby' => 'ID', 'order' => 'ASC', 'meta_key' => '_na_etat', 'meta_value' => 'envoyee' ) ) as $candidate ) {
		$d    = get_post_meta( $candidate, '_na_donnees', true );
		$rang = is_array( $d ) && isset( $d['rubrique_principale'] ) ? array_search( $d['rubrique_principale'], $plugin->rubriques(), true ) : false;
		if ( false !== $rang && ! empty( $d['resp_email'] ) && in_array( $R::etat_de( $candidate ), $D::ETATS_DE_DEPART, true )
			&& 0 === $R::verrou_de( $candidate )['par'] ) {
			$id = (int) $candidate;
			break;
		}
	}
	if ( ! $id ) {
		echo "::error::aucune notice envoyée où écrire à un responsable\n";
		exit( 1 );
	}
	$d['resp_prenom'] = 'Aude';
	$d['resp_nom']    = 'Ferrand';
	$d['resp_email']  = 'resp-demande@example.org';
	update_post_meta( $id, '_na_donnees', wp_slash( $d ) );
	$coord = (int) wp_insert_user( array( 'user_login' => 'coord-demande', 'user_pass' => wp_generate_password( 24 ),
		'user_email' => 'coord-demande@example.org', 'display_name' => 'Paul Durand', 'role' => $R::ROLE ) );
	$R::regler( true, array( $rang => array( $coord ) ) );

	$message = 'Pouvez-vous préciser la datation du four ?';
	$avant   = count( $courriels() );
	$envoi   = $D::envoyer( $id, 'resp', $message, $coord );
	if ( '' !== $envoi ) {
		echo '::error::la demande n’est pas partie : ', $envoi, "\n";
		exit( 1 );
	}
	$reste = $vider_la_file();
	$lien  = '';
	$au_responsable = array_values( array_filter( array_slice( $courriels(), $avant ), function ( $c ) use ( $vers ) {
		return $vers( $c, 'resp-demande@example.org' );
	} ) );
	if ( 1 !== count( $au_responsable ) ) {
		$echecs[] = count( $au_responsable ) . ' courriels au responsable, 1 attendu';
	} else {
		if ( preg_match( '#href="([^"]*notice_reprise=[^"]+)"#', (string) $au_responsable[0]['message'], $m ) ) {
			$lien = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
		}
		if ( ! empty( $au_responsable[0]['attachments'] ) ) {
			$echecs[] = 'le courriel au responsable porte une pièce jointe : ' . wp_json_encode( $au_responsable[0]['attachments'] );
		}
		if ( false === strpos( (string) $au_responsable[0]['message'], esc_html( $message ) ) ) {
			$echecs[] = 'le courriel au responsable ne cite pas le message du coordinateur';
		}
	}
	if ( '' === $lien ) {
		$echecs[] = 'aucun lien de correction dans le courriel au responsable';
	}
	if ( 0 !== $reste ) {
		$echecs[] = $reste . ' courriels encore en file après la demande';
	}
	if ( 'demande' !== $R::etat_de( $id ) ) {
		$echecs[] = 'la notice n’attend pas son responsable : ' . $R::etat_de( $id );
	}
	file_put_contents( $instantane, wp_json_encode( array(
		'id'         => $id,
		'coord'      => $coord,
		'lien'       => $lien,
		'message'    => $message,
		'reponse'    => 'Le four est daté du XIIe siècle par la céramique.',
		'lieu_dit'   => isset( $d['lieu_dit'] ) ? (string) $d['lieu_dit'] : '',
		'version'    => max( 1, (int) get_post_meta( $id, '_na_version', true ) ),
		'notices'    => $tous(),
		'courriels'  => count( $courriels() ),
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	foreach ( $echecs as $e ) {
		echo '::error::', $e, "\n";
	}
	if ( $echecs ) {
		exit( 1 );
	}
	echo 'Demande partie au responsable de la notice ', $id, ", campagne close.\n";
	return;
}

$n  = json_decode( (string) file_get_contents( $instantane ), true );
$id = (int) $n['id'];
$d  = get_post_meta( $id, '_na_donnees', true );

if ( $tous() !== (int) $n['notices'] ) {
	$echecs[] = 'la correction a fait une notice de plus : ' . $tous() . ' au lieu de ' . $n['notices'];
}
if ( ! is_array( $d ) || $n['lieu_dit'] . ' (repris par le responsable)' !== $d['lieu_dit'] ) {
	$echecs[] = 'le lieu-dit corrigé n’est pas dans la notice : ' . ( is_array( $d ) ? $d['lieu_dit'] : '' );
}
$version = (int) get_post_meta( $id, '_na_version', true );
if ( (int) $n['version'] + 1 !== $version ) {
	$echecs[] = 'version ' . $version . ', ' . ( (int) $n['version'] + 1 ) . ' attendue';
}
if ( 'corrigee' !== $R::etat_de( $id ) ) {
	$echecs[] = 'la notice n’est pas « corrigée » : ' . $R::etat_de( $id );
}
if ( null !== $D::demande_de( $id ) || '' !== (string) get_post_meta( $id, $D::META_EMPREINTE, true ) ) {
	$echecs[] = 'la demande reste ouverte après la correction';
}
$lignes = array_values( array_filter( $R::journal_de( $id ), function ( $l ) {
	return 'correction_responsable' === $l['geste'];
} ) );
$ligne  = end( $lignes );
if ( 1 !== count( $lignes ) || 'Aude Ferrand' !== $ligne['par'] || 'responsable' !== $ligne['role'] || 'demande' !== $ligne['etat_avant']
	|| 'corrigee' !== $ligne['etat_apres'] || $version !== (int) $ligne['version']
	|| ! in_array( 'réponse : ' . $n['reponse'], (array) $ligne['quoi'], true ) ) {
	$echecs[] = 'la correction au journal : ' . wp_json_encode( $lignes, JSON_UNESCAPED_UNICODE );
}
$reponse = $D::derniere_reponse( $id );
if ( null === $reponse || $n['reponse'] !== $reponse['reponse'] || (int) $n['coord'] !== (int) $reponse['coordinateur_id'] || $n['message'] !== $reponse['message'] ) {
	$echecs[] = 'la réponse gardée : ' . wp_json_encode( $reponse, JSON_UNESCAPED_UNICODE );
}

// Le courriel au coordinateur : par la file, une fois, sans pièce jointe.
$reste    = $vider_la_file();
$nouveaux = array_slice( $courriels(), (int) $n['courriels'] );
$au_coord = array_values( array_filter( $nouveaux, function ( $c ) use ( $vers ) {
	return $vers( $c, 'coord-demande@example.org' );
} ) );
if ( 0 !== $reste ) {
	$echecs[] = $reste . ' courriels encore en file après la correction';
}
if ( 1 !== count( $au_coord ) ) {
	$echecs[] = count( $au_coord ) . ' courriels au coordinateur, 1 attendu';
} else {
	$c = $au_coord[0];
	if ( ! empty( $c['attachments'] ) ) {
		$echecs[] = 'le courriel au coordinateur porte une pièce jointe : ' . wp_json_encode( $c['attachments'] );
	}
	if ( false === strpos( (string) $c['subject'], 'corrigée par le responsable' ) || false === strpos( (string) $c['message'], esc_html( $n['reponse'] ) )
		|| false === strpos( (string) $c['message'], esc_html( $n['message'] ) ) ) {
		$echecs[] = 'le courriel au coordinateur ne dit pas la correction, le message et la réponse : ' . $c['subject'];
	}
}
foreach ( $nouveaux as $c ) {
	if ( $vers( $c, 'resp-demande@example.org' ) ) {
		$echecs[] = 'un second courriel est parti au responsable : ' . $c['subject'];
	}
}

wp_delete_user( (int) $n['coord'] );
delete_option( $R::OPTION );
foreach ( $echecs as $e ) {
	echo '::error::', $e, "\n";
}
if ( $echecs ) {
	exit( 1 );
}
echo 'Le responsable a corrigé la notice ', $id, ' en place, version ', $version, ' ; le coordinateur en est averti par la file, sans pièce jointe.', "\n";
