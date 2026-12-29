<?php
/**
 * Suppression de l'extension depuis l'administration de WordPress.
 *
 * Les réglages disparaissent toujours, secrets compris : le mot de passe du
 * relais de courriel, le jeton GitHub, la clé Turnstile et l'accès à sDrive
 * n'ont rien à faire
 * dans une base dont l'extension est partie.
 *
 * Les notices et leurs fichiers, eux, sont le travail de la revue : ils
 * restent, sauf demande expresse. Pour les supprimer avec l'extension, il
 * faut le déclarer avant de la supprimer, dans wp-config.php :
 *     define( 'NA_SUPPRIMER_LES_NOTICES', true );
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// La liaison à sDrive se révoque chez sDrive avant de s'oublier ici : sans
// quoi un mot de passe d'application resterait valide, que plus rien ne
// sait retirer.
require_once __DIR__ . '/class-notice-archeomed-sdrive.php';
$sdrive = Notice_Archeomed_Sdrive::liaison();
if ( ! empty( $sdrive['compte'] ) ) {
	Notice_Archeomed_Sdrive::delier();
}

foreach ( array(
	'notice_archeomed_options',
	Notice_Archeomed_Sdrive::OPTION,
	'notice_archeomed_accessibilite',
	'notice_archeomed_candidats',
	'notice_archeomed_relecture',
	'na_relecture_verrou_depot',
	'na_relecture_verrou_courriels',
	'na_etat_des_donnees',
	'na_essais_de_poids',
	'na_derniers_refus',
	'na_sdrive_etat',
	'na_sdrive_verrou',
	Notice_Archeomed_Sdrive::REFUS,
	'na_disque_connu',
	'na_disque_recu',
	'na_annuaire_retires',
	'na_annuaire_supprimes',
	'na_annuaire_gardees',
	'na_essai_pdf',
	'na_essai_pdf_en_cours',
	// L'export vers sDrive : le travail en cours, la liste d'attente, les
	// manifestes des rubriques écrites, et les deux verrous — celui de la
	// tâche et celui, bref, de la liste d'attente.
	'na_export',
	'na_export_attente',
	'na_export_manifestes',
	'na_export_verrou',
	'na_export_attente_verrou',
) as $option ) {
	delete_option( $option );
}
wp_clear_scheduled_hook( 'na_exporter_sur_sdrive' );

// Les liens personnels des coordinateurs : sans l'extension, ils
// n'ouvriraient plus rien, mais le jeton resterait dans la base.
foreach ( array( '_na_lien_relecture', '_na_lien_relecture_cree', '_na_lien_relecture_suivi' ) as $cle ) {
	delete_metadata( 'user', 0, $cle, '', true );
}

// Les demandes au responsable d'opération : l'empreinte du lien qu'il a
// reçu, et les courriels qui attendaient de partir. Le message, les
// réponses et l'état restent avec la notice, comme son journal.
foreach ( array( '_na_relecture_demande_empreinte', '_na_relecture_courriel' ) as $cle ) {
	delete_metadata( 'post', 0, $cle, '', true );
}
wp_clear_scheduled_hook( 'na_courriels_de_relecture' );

// Les rôles de la relecture — l'ancien de la rédaction aussi, s'il restait —
// et la capacité donnée à l'administrateur : un rôle sans extension
// resterait proposé à la création d'un compte. Qui le portait garde son
// compte, sans rôle.
remove_role( 'na_coordinateur' );
remove_role( 'na_direction' );
remove_role( 'na_redaction' );
$administrateur = get_role( 'administrator' );
if ( null !== $administrateur ) {
	$administrateur->remove_cap( 'na_relire' );
	$administrateur->remove_cap( 'na_relire_tout' );
}

// Les attentes qui traînent : saisies gardées après un refus, compteurs
// horaires, dossiers en préparation, diagnostics, noms de dossier, envois
// en arrière-plan retenus.
global $wpdb;
$wpdb->query( $wpdb->prepare(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
	$wpdb->esc_like( '_transient_na_' ) . '%',
	$wpdb->esc_like( '_transient_timeout_na_' ) . '%',
	$wpdb->esc_like( 'na_dossier_' ) . '%',
	$wpdb->esc_like( 'na_page_' ) . '%',
	$wpdb->esc_like( 'na_compteur_' ) . '%'
) );

if ( defined( 'NA_SUPPRIMER_LES_NOTICES' ) && NA_SUPPRIMER_LES_NOTICES ) {
	$notices = get_posts( array(
		'post_type'   => 'na_notice',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	) );
	foreach ( $notices as $id ) {
		wp_delete_post( (int) $id, true );
	}
	$depot   = wp_upload_dir();
	$dossier = trailingslashit( $depot['basedir'] ) . 'notice-archeomed';
	$reel    = realpath( $dossier );
	// Seul le dossier de l'extension, sous celui des téléversements : un
	// lien symbolique ou un chemin inattendu ne mène pas ailleurs.
	if ( false !== $reel && 0 === strpos( $reel, realpath( $depot['basedir'] ) . DIRECTORY_SEPARATOR )
		&& 'notice-archeomed' === basename( $reel ) ) {
		$parcours = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $reel, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $parcours as $element ) {
			if ( $element->isLink() || $element->isFile() ) {
				@unlink( $element->getPathname() );
			} else {
				@rmdir( $element->getPathname() );
			}
		}
		@rmdir( $reel );
	}
}

// Le répertoire de passage, hors des téléversements. Les ateliers d'un
// dossier Métopes et les copies faites pour un courriel n'appartiennent à
// aucune notice : ils partent toujours. Le reste — les fichiers
// « notice-archeomed-* » — porte les originaux qu'une notice n'a pas encore
// rangés sur sDrive, et ce qu'un envoi manqué a mis de côté : cela ne
// s'efface qu'avec les notices. Le dossier part ensuite, s'il est vide.
$passage = realpath( trailingslashit( get_temp_dir() ) . 'notice-archeomed-tmp' );
if ( false !== $passage && 'notice-archeomed-tmp' === basename( $passage ) && is_dir( $passage ) && ! is_link( $passage ) ) {
	$tout     = defined( 'NA_SUPPRIMER_LES_NOTICES' ) && NA_SUPPRIMER_LES_NOTICES;
	$a_vider  = array();
	$fichiers = array();
	foreach ( (array) scandir( $passage ) as $nom ) {
		if ( '.' === $nom || '..' === $nom || ! is_string( $nom ) ) {
			continue;
		}
		$chemin = $passage . DIRECTORY_SEPARATOR . $nom;
		if ( is_link( $chemin ) || is_file( $chemin ) ) {
			if ( $tout ) {
				$fichiers[] = $chemin;
			}
		} elseif ( is_dir( $chemin ) && ( $tout || 0 === strpos( $nom, 'atelier-' ) || 0 === strpos( $nom, 'courriel-' ) ) ) {
			$a_vider[] = $chemin;
		}
	}
	foreach ( $fichiers as $chemin ) {
		@unlink( $chemin );
	}
	// Un lien symbolique s'efface sans être suivi : rien ne sort du dossier.
	foreach ( $a_vider as $dossier ) {
		$parcours = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dossier, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $parcours as $element ) {
			if ( $element->isLink() || $element->isFile() ) {
				@unlink( $element->getPathname() );
			} else {
				@rmdir( $element->getPathname() );
			}
		}
		@rmdir( $dossier );
	}
	@rmdir( $passage );
}
