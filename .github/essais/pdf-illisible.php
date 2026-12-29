<?php
/**
 * Un serveur qui déclare le PDF sans savoir le lire.
 *
 * Une campagne d'essai de mille dépôts, sur un WordPress dont l'Imagick
 * n'avait pas Ghostscript, a trouvé ceci : ImageMagick nommait le PDF parmi
 * ses formats, toute lecture échouait, et le plugin, qui le croyait sur
 * parole, ne faisait pas convertir les PDF par le navigateur. Pas une des
 * cent vingt-cinq figures en PDF n'était dans le Word, ni image ni texte de
 * remplacement ; le lisez-moi recopiait l'erreur de Ghostscript ; le disque
 * gardait les originaux.
 *
 * Lancé par « wp eval-file » sur un WordPress dont PHP a Imagick, en trois
 * temps que la variable NA_ESSAI_PDF désigne :
 *
 *   reel     Ghostscript ôté : le format est déclaré, la lecture échoue.
 *   lisible  Ghostscript rendu et la politique d'ImageMagick ouverte : le
 *            verdict gardé tient jusqu'à ce qu'on refasse l'essai, puis le
 *            serveur lit le PDF lui-même.
 *   simule   le même serveur, avec NA_PDF_ILLISIBLE : le plugin fait comme
 *            si la lecture échouait, sans toucher au verdict de l'essai.
 *
 * @package notice-archeomed
 */

$plugin = isset( $GLOBALS['notice_archeomed_plugin'] ) ? $GLOBALS['notice_archeomed_plugin'] : null;
if ( ! $plugin instanceof Notice_Archeomed_Pactols ) {
	WP_CLI::line( "::error::L'instance du plugin n'est pas globale : \$notice_archeomed_plugin est introuvable." );
	WP_CLI::halt( 1 );
}
$mode = (string) getenv( 'NA_ESSAI_PDF' );
if ( ! in_array( $mode, array( 'reel', 'lisible', 'simule' ), true ) ) {
	WP_CLI::line( '::error::NA_ESSAI_PDF vaut « reel », « lisible » ou « simule », et non « ' . $mode . ' ».' );
	WP_CLI::halt( 1 );
}

// « wp eval-file » exécute ce fichier dans une fonction : le compte des
// échecs doit être global pour que les fonctions le voient.
$GLOBALS['na_pdf_ratees'] = 0;

/** Une vérification : un trait de réussite, ou l'échec en annotation, avec ce qu'on a obtenu. */
function na_pdf_verifier( $vrai, $quoi, $obtenu = null ) {
	if ( $vrai ) {
		WP_CLI::log( '  ✓ ' . $quoi );
		return;
	}
	++$GLOBALS['na_pdf_ratees'];
	$detail = ( null === $obtenu ) ? '' : ' — obtenu : ' . str_replace( array( "\r", "\n" ), ' ', var_export( $obtenu, true ) );
	WP_CLI::line( '::error::' . $quoi . $detail );
}

/** Appelle une méthode privée. */
function na_pdf_appel( $objet, $methode, array $args = array() ) {
	$r = new ReflectionMethod( $objet, $methode );
	$r->setAccessible( true );
	return $r->invokeArgs( is_object( $objet ) ? $objet : null, $args );
}

/** Ce qu'un texte destiné à la rédaction ne doit jamais porter : l'erreur du système, un chemin du serveur. */
function na_pdf_sans_trace_du_systeme( $texte ) {
	return ! preg_match( '/\bgs\b|ghostscript|failedtoexecute|not authorized|delegate|policy|magick-|notice-archeomed-tmp|notice-archeomed-sdrive|\/tmp\/|Imagick absente/i', (string) $texte );
}

$P       = 'Notice_Archeomed_Paquet';
$dossier = trailingslashit( get_temp_dir() ) . 'na-essai-pdf-' . $mode;
wp_mkdir_p( $dossier );

// Un vrai PDF, celui de l'essai du plugin ; un TIFF fabriqué par Imagick ;
// deux JPEG comme ceux qu'un navigateur tire d'un PDF.
$pdf = $dossier . '/plan-de-l-auteur.pdf';
file_put_contents( $pdf, Notice_Archeomed_Paquet::pdf_d_essai() );
$tif = $dossier . '/scan-de-l-auteur.tif';
$im  = new Imagick();
$im->newImage( 60, 40, new ImagickPixel( 'rgb(90,120,150)' ) );
$im->setImageFormat( 'tiff' );
$im->writeImage( $tif );
$im->clear();
$jpeg_de = function ( $l, $h, $nom ) use ( $dossier ) {
	$chemin = $dossier . '/' . $nom;
	$img    = imagecreatetruecolor( $l, $h );
	imagefilledrectangle( $img, 0, 0, $l - 1, $h - 1, imagecolorallocate( $img, 90, 120, 160 ) );
	imagejpeg( $img, $chemin, 90 );
	imagedestroy( $img );
	return $chemin;
};
$conv_hr = $jpeg_de( 400, 300, 'conv-hr.jpg' );
$conv_br = $jpeg_de( 200, 150, 'conv-br.jpg' );

$alt  = 'Plan des fouilles du château et de ses abords';
$item = function ( $rang, $titre ) use ( $alt ) {
	return array( 'rang' => $rang, 'titre' => $titre, 'legende' => 'Légende de la figure ' . $rang . '.',
		'credits' => 'DAO A. Ferrand', 'alt' => $alt );
};
$saisie = array(
	'commune' => 'Caen', 'lieu_dit' => 'Château', 'lieux' => array( array( 'nom' => 'Caen', 'ark' => '' ) ),
	'rubrique_principale' => 'I. Constructions et habitats civils', 'renvoi_1' => '', 'renvoi_2' => '', 'departement' => 'Calvados',
	'annee' => '2025', 'num_autorisation' => 'A-12', 'id_patriarche' => '', 'rapport_lien' => '', 'originaux_lien' => '',
	'resp_prenom' => 'Aude', 'resp_nom' => 'Ferrand', 'resp_inst' => 'Inrap', 'resp_email' => 'a@example.org',
	'coresp_prenom' => '', 'coresp_nom' => '', 'coresp_inst' => '', 'coresp_email' => '',
	'coauteur_prenom' => '', 'coauteur_nom' => '', 'coauteur_inst' => '', 'coauteur_email' => '',
	'commentaires' => '', 'texte_notice' => '<p>Le texte.</p>', 'remplace' => '', 'organismes' => array( 'Inrap' ), 'organisme' => 'Inrap',
	'illustrations' => array(), 'nature' => 'Fouille préventive', 'nature_items' => array(),
	'pactols_places_items' => array( array( 'label' => 'Normandie', 'ark' => '' ) ), 'avis' => array(),
);

/** Le dossier d'une rubrique : le plan rendu, le lisez-moi et ce que l'atelier contient. */
$assembler = function ( $notices ) {
	$paquet = new Notice_Archeomed_Paquet();
	$erreur = '';
	$plan   = $paquet->preparer( 'I. Constructions et habitats civils', $notices, $erreur );
	$atelier = new ReflectionProperty( $paquet, 'atelier' );
	$atelier->setAccessible( true );
	$racine   = (string) $atelier->getValue( $paquet );
	$fichiers = array();
	foreach ( array( 'icono/hr', 'icono/br', 'icono/originaux' ) as $sous ) {
		foreach ( (array) glob( $racine . '/' . $sous . '/*' ) as $f ) {
			$fichiers[] = $sous . '/' . basename( $f );
		}
	}
	$lisez_moi = na_pdf_appel( $paquet, 'lisez_moi' );
	$paquet->nettoyer();
	return array( 'plan' => $plan, 'erreur' => $erreur, 'fichiers' => $fichiers, 'lisez_moi' => $lisez_moi );
};
$figure = function ( $plan, $n ) {
	foreach ( (array) $plan as $par_rang ) {
		if ( isset( $par_rang[ $n ] ) ) {
			return $par_rang[ $n ];
		}
	}
	return null;
};
/** La ligne du tableau Hébergement qui dit le PDF. */
$ligne_pdf = function () {
	foreach ( Notice_Archeomed_Settings::etat_du_serveur() as $l ) {
		if ( 'Imagick : PDF' === $l['quoi'] ) {
			return $l;
		}
	}
	return null;
};

WP_CLI::log( 'Le serveur (' . $mode . ')' );
na_pdf_verifier( Notice_Archeomed_Paquet::imagick_disponible(), 'Imagick est là' );
na_pdf_verifier( ! empty( Imagick::queryFormats( 'PDF' ) ), 'ImageMagick déclare le PDF parmi ses formats', Imagick::queryFormats( 'P*' ) );

if ( 'reel' === $mode ) {
	WP_CLI::log( 'L’essai de lecture' );
	delete_option( $P::ESSAI_PDF );
	$essai = Notice_Archeomed_Paquet::essai_du_pdf();
	na_pdf_verifier( empty( $essai['lisible'] ) && '' !== (string) $essai['cause'],
		'le PDF déclaré ne se lit pas, et l’essai le dit, avec sa cause', $essai );
	na_pdf_verifier( false === strpos( (string) $essai['cause'] . (string) $essai['detail'], '/tmp/' )
		&& false === strpos( (string) $essai['detail'], 'magick-' ),
		'ni la cause ni le détail ne portent de chemin du serveur', $essai );
	$garde = get_option( $P::ESSAI_PDF );
	$magick = Imagick::getVersion();
	na_pdf_verifier( is_array( $garde ) && empty( $garde['lisible'] )
		&& false !== strpos( (string) $garde['cle'], Notice_Archeomed_Export::version() )
		&& false !== strpos( (string) $garde['cle'], (string) $magick['versionString'] ),
		'le verdict se garde, à la version du plugin et à celle d’ImageMagick', $garde );

	// Le verdict gardé sert tant qu'il vaut : un verdict récent, de la même
	// version, est rendu tel quel — on le force ici à « se lit » pour le voir.
	update_option( $P::ESSAI_PDF, array_merge( $garde, array( 'lisible' => true ) ) );
	na_pdf_verifier( true === Notice_Archeomed_Paquet::pdf_lisible(), 'un verdict récent, de la même version, se garde sans refaire l’essai' );
	update_option( $P::ESSAI_PDF, array_merge( $garde, array( 'lisible' => true, 'cle' => '3.0 | ImageMagick 6.0.0' ) ) );
	na_pdf_verifier( false === Notice_Archeomed_Paquet::pdf_lisible(), 'une autre version du plugin ou d’ImageMagick fait refaire l’essai' );
	update_option( $P::ESSAI_PDF, array_merge( $garde, array( 'lisible' => true, 'le' => time() - 2 * DAY_IN_SECONDS ) ) );
	na_pdf_verifier( false === Notice_Archeomed_Paquet::pdf_lisible(), 'un verdict de plus d’un jour se refait' );
	update_option( $P::ESSAI_PDF, array_merge( $garde, array( 'lisible' => true ) ) );
	na_pdf_verifier( empty( Notice_Archeomed_Paquet::essai_du_pdf( true )['lisible'] ) && false === Notice_Archeomed_Paquet::pdf_lisible(),
		'l’essai demandé se refait, quel que soit le verdict gardé' );

	WP_CLI::log( 'Le verdict pendant l’essai' );
	global $wpdb;
	$marquer = function ( $debut ) use ( $wpdb, $P ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $P::ESSAI_PDF_EN_COURS ) );
		if ( null !== $debut ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$P::ESSAI_PDF_EN_COURS, (string) $debut ) );
		}
	};
	$marque = function () use ( $wpdb, $P ) {
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $P::ESSAI_PDF_EN_COURS ) );
	};
	$garde = get_option( $P::ESSAI_PDF );
	na_pdf_verifier( null === $marque(), 'un essai fini ne laisse pas de marque' );
	// Un verdict périmé « se lit », et un essai en route ailleurs : on s'en
	// tient au verdict d'avant, sans rien écrire.
	$perime = array_merge( $garde, array( 'lisible' => true, 'le' => time() - 2 * DAY_IN_SECONDS ) );
	update_option( $P::ESSAI_PDF, $perime );
	$marquer( time() - 10 );
	na_pdf_verifier( true === Notice_Archeomed_Paquet::pdf_lisible() && get_option( $P::ESSAI_PDF ) === $perime,
		'pendant l’essai d’une autre requête, le verdict d’avant sert et reste en place', get_option( $P::ESSAI_PDF ) );
	// La marque d'un essai qui n'a jamais rendu : le processus est tombé.
	$marquer( time() - $P::ESSAI_PDF_LIMITE - 60 );
	$tombe = Notice_Archeomed_Paquet::essai_du_pdf();
	$garde = get_option( $P::ESSAI_PDF );
	na_pdf_verifier( empty( $tombe['lisible'] ) && $P::ESSAI_PDF_TOMBE === $tombe['cause'] && ! empty( $garde['durable'] )
		&& (int) $garde['le'] >= time() - 5 && null === $marque(),
		'un essai mort se dit, pour un jour, sans se refaire', array( $tombe, $garde, $marque() ) );
	// Un échec qui peut être passager ne vaut qu'une heure.
	$passager = array_merge( $garde, array( 'durable' => false, 'cause' => 'ImageMagick n’a pas su dessiner le PDF d’essai' ) );
	update_option( $P::ESSAI_PDF, array_merge( $passager, array( 'le' => time() - 30 * MINUTE_IN_SECONDS ) ) );
	Notice_Archeomed_Paquet::essai_du_pdf();
	na_pdf_verifier( (int) get_option( $P::ESSAI_PDF )['le'] <= time() - 29 * MINUTE_IN_SECONDS,
		'un échec passager d’une demi-heure se garde', get_option( $P::ESSAI_PDF ) );
	update_option( $P::ESSAI_PDF, array_merge( $passager, array( 'le' => time() - 2 * HOUR_IN_SECONDS ) ) );
	Notice_Archeomed_Paquet::essai_du_pdf();
	na_pdf_verifier( (int) get_option( $P::ESSAI_PDF )['le'] >= time() - 60 && null === $marque(),
		'un échec passager de plus d’une heure se refait', get_option( $P::ESSAI_PDF ) );
	update_option( $P::ESSAI_PDF, array_merge( $passager, array( 'durable' => true, 'le' => time() - 2 * HOUR_IN_SECONDS ) ) );
	Notice_Archeomed_Paquet::essai_du_pdf();
	na_pdf_verifier( (int) get_option( $P::ESSAI_PDF )['le'] <= time() - 2 * HOUR_IN_SECONDS + 60,
		'un refus durable de deux heures se garde', get_option( $P::ESSAI_PDF ) );
	Notice_Archeomed_Paquet::essai_du_pdf( true );

	WP_CLI::log( 'Le PDF traité comme sans Imagick, le TIFF non' );
	na_pdf_verifier( false === Notice_Archeomed_Paquet::lisible_ici( $pdf ) && true === Notice_Archeomed_Paquet::lisible_ici( $tif )
		&& true === Notice_Archeomed_Paquet::lisible_ici( $conv_br ),
		'le PDF ne se lit pas ici, le TIFF et le JPEG si' );
	$conv = $plugin->reglages_de_conversion();
	na_pdf_verifier( true === $conv['imagick'] && false === $conv['pdf'] && '' !== $conv['pdfjs'],
		'le formulaire apprend que le serveur lit le TIFF et non le PDF, et reçoit le lecteur de PDF', $conv );
	$l = $ligne_pdf();
	na_pdf_verifier( null !== $l && 0 === strpos( $l['constate'], 'ne se lit pas' ) && false !== strpos( $l['pourquoi'], $essai['cause'] )
		&& false !== strpos( $l['pourquoi'], 'navigateur' ) && false === strpos( $l['pourquoi'], '/tmp/' ),
		'la page Hébergement dit que le PDF ne se lit pas, pourquoi, et que le navigateur le convertit', $l );

	WP_CLI::log( 'Le dossier d’une rubrique' );
	$d = array_merge( $saisie, array( 'illustrations' => array( $item( 1, 'Plan des fouilles' ), $item( 2, 'Scan' ), $item( 3, 'Plan converti' ) ) ) );
	$r = $assembler( array( array(
		'id'            => 0,
		'd'             => $d,
		'illustrations' => array( $pdf, $tif, $pdf ),
		'conversions'   => array( 3 => array( 'hr' => $conv_hr, 'br' => $conv_br ) ),
	) ) );
	$f1 = $figure( $r['plan'], 1 );
	$f2 = $figure( $r['plan'], 2 );
	$f3 = $figure( $r['plan'], 3 );
	na_pdf_verifier( is_array( $f1 ) && 'le serveur ne sait pas lire ce PDF, et la figure n’a pas été convertie dans le navigateur de l’auteur' === $f1['manque']
		&& preg_match( '#^icono/hr/[^/]+\.pdf$#', (string) $f1['original'] ) && in_array( $f1['original'], $r['fichiers'], true ),
		'un PDF illisible et non converti ne disparaît pas : sa cause et son original, recopié dans icono/hr', array( $f1, $r['fichiers'] ) );
	na_pdf_verifier( is_array( $f2 ) && ! empty( $f2['fichier'] ) && in_array( $f2['fichier'], $r['fichiers'], true ),
		'le TIFF garde Imagick : le serveur en tire sa basse définition', array( $f2, $r['fichiers'] ) );
	$hr3 = preg_grep( '#^icono/hr/.*_3\.(jpg|pdf)$#', $r['fichiers'] );
	na_pdf_verifier( is_array( $f3 ) && ! empty( $f3['fichier'] ) && 1 === count( $hr3 ) && '.jpg' === substr( (string) reset( $hr3 ), -4 ),
		'un PDF converti par le navigateur prend ses deux JPEG', array( $f3, $r['fichiers'] ) );
	$lignes_f1 = array_values( preg_grep( '/_1\.pdf : /', explode( "\r\n", $r['lisez_moi'] ) ) );
	na_pdf_verifier( 1 === count( $lignes_f1 ) && false !== strpos( $lignes_f1[0], 'le serveur ne sait pas lire ce PDF' )
		&& false !== strpos( $lignes_f1[0], 'L’original est recopié dans icono/hr/' ) && false !== strpos( $lignes_f1[0], 'texte de remplacement' ),
		'le lisez-moi dit la cause en une ligne, où est l’original, et ce que le Word en garde', $r['lisez_moi'] );
	na_pdf_verifier( na_pdf_sans_trace_du_systeme( $r['lisez_moi'] ) && false === strpos( $r['lisez_moi'], 'plan-de-l-auteur' ),
		'le lisez-moi ne recopie ni l’erreur du système, ni un chemin, ni un nom de fichier du serveur', $r['lisez_moi'] );

	WP_CLI::log( 'L’export d’une rubrique' );
	// La copie rapatriée de sDrive porte un nom tiré au sort : le lisez-moi
	// de l'export ne doit pas le reprendre.
	$rapatrie = trailingslashit( get_temp_dir() ) . 'notice-archeomed-sdrive-Ab12Cd34-Fig_1_v1_plan.pdf';
	copy( $pdf, $rapatrie );
	$export = new Notice_Archeomed_Paquet();
	$erreur = '';
	$export->commencer( 'I. Constructions et habitats civils', $erreur, false );
	$mesure = $export->poser_une_figure( $rapatrie, 'AM_1_Caen_Chateau_1', array() );
	$texte  = $export->lisez_moi_de_l_export();
	$export->nettoyer();
	@unlink( $rapatrie );
	na_pdf_verifier( is_array( $mesure ) && 'icono/hr/AM_1_Caen_Chateau_1.pdf' === $mesure['original'] && empty( $mesure['fichier'] ),
		'à l’export, la figure revient avec sa cause, et non vide', $mesure );
	na_pdf_verifier( false !== strpos( $texte, 'AM_1_Caen_Chateau_1.pdf : le serveur ne sait pas lire ce PDF' )
		&& na_pdf_sans_trace_du_systeme( $texte ) && 1 === $export->avis(),
		'le lisez-moi de l’export dit la cause en clair, une fois, sous le nom de la figure', $texte );

	WP_CLI::log( 'Le Word du dossier' );
	$avec = $d;
	$avec['illustrations'] = array( array_merge( $item( 1, 'Plan des fouilles' ), array( 'figure' => $f1 ) ) );
	$doc = new Notice_Archeomed_DOCX( Notice_Archeomed_Pactols::feuille_de_style( 'docx' ) );
	na_pdf_appel( $plugin, 'remplir_le_document', array( $doc, $avec ) );
	$corps = new ReflectionProperty( $doc, 'body' );
	$corps->setAccessible( true );
	$xml = str_replace( array( "\u{00A0}", "\u{202F}" ), ' ', implode( '', $corps->getValue( $doc ) ) );
	$cadre = preg_match( '#<w:p>(?:(?!</w:p>).)*Figure non reproduite(?:(?!</w:p>).)*</w:p>#su', $xml, $m ) ? $m[0] : '';
	na_pdf_verifier( '' !== $cadre && false !== strpos( $cadre, '<w:pBdr>' ) && false !== strpos( $cadre, 'le serveur ne sait pas lire ce PDF' )
		&& false !== strpos( $cadre, $f1['original'] ) && false !== strpos( $cadre, $alt ),
		'le Word pose à la place de l’image un cadre : la cause, l’original et le texte de remplacement', $cadre );
	na_pdf_verifier( false !== strpos( $xml, 'Plan des fouilles' ) && false !== strpos( $xml, 'Légende de la figure 1' ) && false === strpos( $xml, 'descr=' ),
		'le titre et la légende restent, et aucune image vide n’est posée', $xml );
	$html = str_replace( array( "\u{00A0}", "\u{202F}", '&nbsp;' ), ' ',
		(string) na_pdf_appel( $plugin, 'page_de_relecture', array( 'I. Constructions et habitats civils', array( $avec ) ) ) );
	na_pdf_verifier( false !== strpos( $html, 'Figure non reproduite' ) && false !== strpos( $html, 'le serveur ne sait pas lire ce PDF' ),
		'la page de relecture du dossier dit la même cause' );

	WP_CLI::log( 'Le Word de la notice, le courriel et le rangement' );
	$gardee = $dossier . '/gardee-plan.pdf';
	$photo  = $jpeg_de( 120, 90, 'gardee-photo.jpg' );
	copy( $pdf, $gardee );
	$id = wp_insert_post( array( 'post_type' => Notice_Archeomed_File::CPT, 'post_status' => 'private', 'post_title' => 'Essai PDF' ) );
	update_post_meta( $id, '_na_donnees', array_merge( $saisie, array( 'illustrations' => array( $item( 1, 'Plan des fouilles' ), $item( 2, 'Photo' ) ) ) ) );
	update_post_meta( $id, '_na_illustrations', array( $gardee, $photo ) );
	$apercus = na_pdf_appel( $plugin, 'fabriquer_les_apercus', array( array( $gardee ), array( 'illustrations' => array( array( 'rang' => 1 ) ) ) ) );
	$apercus_conv = na_pdf_appel( $plugin, 'fabriquer_les_apercus', array( array( $gardee ), array( 'illustrations' => array( array( 'rang' => 1 ) ) ),
		array( 1 => array( 'br' => $conv_br ) ) ) );
	na_pdf_verifier( array() === $apercus && isset( $apercus_conv[1]['apercu'] ) && file_exists( $apercus_conv[1]['apercu'] ),
		'sans conversion, pas d’aperçu ; avec celle du navigateur, l’aperçu s’en tire', array( $apercus, $apercus_conv ) );
	if ( isset( $apercus_conv[1]['apercu'] ) ) {
		@unlink( $apercus_conv[1]['apercu'] );
	}
	$d_notice = na_pdf_appel( $plugin, 'saisie_de', array( $id, true ) );
	$marque   = isset( $d_notice['illustrations'][0]['figure'] ) ? $d_notice['illustrations'][0]['figure'] : null;
	na_pdf_verifier( is_array( $marque ) && 'le serveur ne sait pas lire ce PDF' === $marque['manque'],
		'la saisie du Word de la notice et du fascicule marque la figure sans aperçu', $d_notice['illustrations'] );
	$chemin = na_pdf_appel( $plugin, 'fabriquer_le_document', array( $d_notice ) );
	$xml_notice = ( '' !== $chemin && file_exists( $chemin ) ) ? (string) file_get_contents( 'zip://' . $chemin . '#word/document.xml' ) : '';
	$xml_notice = str_replace( array( "\u{00A0}", "\u{202F}" ), ' ', $xml_notice );
	na_pdf_verifier( false !== strpos( $xml_notice, 'Figure non reproduite' ) && false !== strpos( $xml_notice, $alt )
		&& false !== strpos( $xml_notice, 'le serveur ne sait pas lire ce PDF' ),
		'le Word de la notice garde la figure : un cadre, sa cause et son texte de remplacement', $chemin );
	if ( '' !== $chemin ) {
		@unlink( $chemin );
	}
	$avis = na_pdf_appel( $plugin, 'avis_des_figures_non_lues', array( $id ) );
	na_pdf_verifier( false !== strpos( $avis, 'le serveur ne sait pas lire ce PDF' ) && na_pdf_sans_trace_du_systeme( $avis ),
		'le courriel de la rédaction dit en clair quelle figure le serveur n’a pas lue', $avis );

	// Rangé sur sDrive, vérifié, aperçus tentés : le PDF illisible s'efface
	// d'ici comme les autres ; la photo sans aperçu, que le serveur sait
	// lire, reste.
	update_post_meta( $id, '_na_etat', 'envoyee' );
	update_post_meta( $id, '_na_version', 1 );
	update_post_meta( $id, '_na_apercus_tente', time() );
	update_post_meta( $id, '_na_sdrive', array(
		$gardee => array( 'distant' => 'AM/originaux/Caen/Fig_1_v1_plan.pdf', 'taille' => filesize( $gardee ), 'le' => time() ),
		$photo  => array( 'distant' => 'AM/originaux/Caen/Fig_2_v1_photo.jpg', 'taille' => filesize( $photo ), 'le' => time() ),
	) );
	// Un sDrive relié, qui tient les deux copies à leur taille : la purge la
	// relit chez lui avant d'effacer.
	$garde_liaison = get_option( Notice_Archeomed_Sdrive::OPTION );
	update_option( Notice_Archeomed_Sdrive::OPTION, array(
		'serveur' => 'https://sdrive.cnrs.fr',
		'compte'  => 'revue',
		'id'      => 'revue',
		'scelle'  => na_pdf_appel( 'Notice_Archeomed_Sdrive', 'sceller', array( 'mot-d-essai' ) ),
		'dossier' => 'Revue',
	), false );
	$base    = 'https://sdrive.cnrs.fr/remote.php/dav/files/revue/Revue/';
	$tailles = array( 'AM/originaux/Caen/Fig_1_v1_plan.pdf' => filesize( $gardee ), 'AM/originaux/Caen/Fig_2_v1_photo.jpg' => filesize( $photo ) );
	$distant = function ( $pre, $args, $url ) use ( $base, $tailles ) {
		if ( 0 !== strpos( $url, $base ) ) {
			return $pre;
		}
		$relatif = rawurldecode( substr( $url, strlen( $base ) ) );
		$taille  = isset( $tailles[ $relatif ] ) ? (int) $tailles[ $relatif ] : -1;
		return array(
			'headers'  => array(),
			'body'     => $taille < 0 ? '' : '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:"><d:response><d:propstat><d:prop><d:getcontentlength>'
				. $taille . '</d:getcontentlength></d:prop></d:propstat></d:response></d:multistatus>',
			'response' => array( 'code' => $taille < 0 ? 404 : 207, 'message' => '' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	add_filter( 'pre_http_request', $distant, 10, 3 );
	na_pdf_appel( 'Notice_Archeomed_Rangement', 'purger', array( $id, array( $gardee, $photo ), microtime( true ) + 60 ) );
	remove_filter( 'pre_http_request', $distant, 10 );
	if ( false === $garde_liaison ) {
		delete_option( Notice_Archeomed_Sdrive::OPTION );
	} else {
		update_option( Notice_Archeomed_Sdrive::OPTION, $garde_liaison, false );
	}
	clearstatcache();
	na_pdf_verifier( ! file_exists( $gardee ) && file_exists( $photo ),
		'le PDF illisible, rangé et vérifié, quitte le disque ; la photo sans aperçu reste', array( file_exists( $gardee ), file_exists( $photo ) ) );
	na_pdf_verifier( Notice_Archeomed_Rangement::present( $id, $gardee ), 'l’original reste présent pour la notice, sur sDrive' );
	wp_delete_post( $id, true );
	@unlink( $photo );

	// L'essai se laisse sur le verdict réel, pour le temps suivant.
	Notice_Archeomed_Paquet::essai_du_pdf( true );
}

if ( 'lisible' === $mode ) {
	WP_CLI::log( 'Ghostscript rendu' );
	na_pdf_verifier( false === Notice_Archeomed_Paquet::pdf_lisible(),
		'le verdict gardé tient tant qu’on ne refait pas l’essai : rien n’a changé de version' );
	$l = $ligne_pdf();
	na_pdf_verifier( null !== $l && 'se lit' === $l['constate'] && 'ok' === $l['etat'],
		'la page Hébergement refait l’essai, et dit que le PDF se lit', $l );
	na_pdf_verifier( true === Notice_Archeomed_Paquet::pdf_lisible(), 'le formulaire suit le verdict que la page a refait' );
	$conv = $plugin->reglages_de_conversion();
	na_pdf_verifier( true === $conv['pdf'] && '' === $conv['pdfjs'], 'le navigateur ne convertit plus le PDF', $conv );
	$r  = $assembler( array( array(
		'id'            => 0,
		'd'             => array_merge( $saisie, array( 'illustrations' => array( $item( 1, 'Plan' ) ) ) ),
		'illustrations' => array( $pdf ),
	) ) );
	$f1 = $figure( $r['plan'], 1 );
	na_pdf_verifier( is_array( $f1 ) && ! empty( $f1['fichier'] ) && in_array( $f1['fichier'], $r['fichiers'], true ),
		'le serveur tire lui-même la basse définition du PDF', array( $f1, $r['fichiers'], $r['lisez_moi'] ) );
}

if ( 'simule' === $mode ) {
	WP_CLI::log( 'NA_PDF_ILLISIBLE' );
	$essai = Notice_Archeomed_Paquet::essai_du_pdf();
	$garde = get_option( $P::ESSAI_PDF );
	na_pdf_verifier( false === Notice_Archeomed_Paquet::pdf_lisible() && false !== strpos( $essai['cause'], 'NA_PDF_ILLISIBLE' ),
		'la constante fait comme si le PDF ne se lisait pas, et se nomme', $essai );
	na_pdf_verifier( is_array( $garde ) && ! empty( $garde['lisible'] ), 'le verdict réel de l’essai reste intact', $garde );
	$conv = $plugin->reglages_de_conversion();
	na_pdf_verifier( true === $conv['imagick'] && false === $conv['pdf'] && '' !== $conv['pdfjs'],
		'le formulaire fait convertir le PDF, et laisse le TIFF au serveur', $conv );
	$r  = $assembler( array( array(
		'id'            => 0,
		'd'             => array_merge( $saisie, array( 'illustrations' => array( $item( 1, 'Plan' ), $item( 2, 'Scan' ) ) ) ),
		'illustrations' => array( $pdf, $tif ),
	) ) );
	$f1 = $figure( $r['plan'], 1 );
	$f2 = $figure( $r['plan'], 2 );
	na_pdf_verifier( is_array( $f1 ) && ! empty( $f1['manque'] ) && is_array( $f2 ) && ! empty( $f2['fichier'] )
		&& na_pdf_sans_trace_du_systeme( $r['lisez_moi'] ),
		'le dossier traite le PDF comme illisible et le TIFF comme lu', array( $f1, $f2, $r['lisez_moi'] ) );
}

foreach ( (array) glob( $dossier . '/*' ) as $f ) {
	@unlink( $f );
}
@rmdir( $dossier );

if ( $GLOBALS['na_pdf_ratees'] > 0 ) {
	WP_CLI::line( '::error::' . $GLOBALS['na_pdf_ratees'] . ' vérification(s) ratée(s) sur le PDF (' . $mode . ').' );
	WP_CLI::halt( 1 );
}
WP_CLI::success( 'Le PDF (' . $mode . ') : tout est juste.' );
