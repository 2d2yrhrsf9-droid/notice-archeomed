<?php
/**
 * Compose la campagne fictive : les images, puis mille notices et les envois
 * qui doivent être refusés, avec ce qu'on attend de chacun.
 *
 * Usage : php generer.php <adresse du site> <dossier de sortie> <NA_PAGE_ID>
 *
 * Les listes du formulaire (rubriques, sous-rubriques, cadres, natures) sont
 * lues sur la page servie ; les natures de figure sont données par la
 * variable NA_TYPES (clefs séparées par des virgules). Le tirage est
 * toujours le même.
 */

$site   = rtrim( $argv[1], '/' );
$sortie = rtrim( $argv[2], '/' );
$page   = file_get_contents( $site . '/?page_id=' . $argv[3] );
@mkdir( $sortie . '/images', 0777, true );
mt_srand( 20261228 );
$types_de_figure = explode( ',', getenv( 'NA_TYPES' ) );

$dom = new DOMDocument();
@$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $page );
$xp     = new DOMXPath( $dom );
$valeurs = function ( $requete ) use ( $xp ) {
	$v = array();
	foreach ( $xp->query( $requete ) as $n ) {
		if ( '' !== $n->getAttribute( 'value' ) ) {
			$v[] = $n->getAttribute( 'value' );
		}
	}
	return $v;
};
$rubriques = $valeurs( '//select[@id="na-rubrique"]/option' );
$matieres  = $valeurs( '//select[@id="na-matiere"]/option' );
$cadres    = $valeurs( '//input[@name="cadre[]"]' );
$natures   = $valeurs( '//input[@name="nature[]"]' );
if ( count( $rubriques ) < 7 || count( $matieres ) < 3 || count( $cadres ) < 2 || count( $natures ) < 8 ) {
	fwrite( STDERR, "Listes du formulaire illisibles.\n" );
	exit( 1 );
}

/* ── Les images ─────────────────────────────────────────────────────────── */

function image_de_base( $l, $h, $graine ) {
	$i = new Imagick();
	$i->setOption( 'seed', (string) $graine );
	$i->newPseudoImage( 640, 440, 'plasma:fractal' );
	$i->resizeImage( $l, $h, Imagick::FILTER_TRIANGLE, 1 );
	$d = new ImagickDraw();
	$d->setFillColor( 'rgba(40,30,20,0.6)' );
	for ( $k = 0; $k < 12; $k++ ) {
		$x = mt_rand( 0, (int) ( $l * 0.8 ) );
		$y = mt_rand( 0, (int) ( $h * 0.8 ) );
		$d->rectangle( $x, $y, $x + mt_rand( 10, (int) ( $l / 5 ) ), $y + mt_rand( 10, (int) ( $h / 5 ) ) );
	}
	$i->drawImage( $d );
	return $i;
}
function ecrire( $i, $chemin, $format, $qualite = 82 ) {
	$i->setImageFormat( $format );
	$i->setImageCompressionQuality( $qualite );
	$i->writeImage( $chemin );
	$i->clear();
}
$img  = $sortie . '/images/';
$pool = array();
for ( $k = 1; $k <= 4; $k++ ) {
	ecrire( image_de_base( 1600, 1100, $k ), $img . "rvb$k.jpg", 'jpeg' );
	$pool['jpeg'][] = array( $img . "rvb$k.jpg", 'jpg', 'image/jpeg' );
}
for ( $k = 1; $k <= 2; $k++ ) {
	$i = image_de_base( 1500, 1000, 10 + $k );
	$i->transformImageColorspace( Imagick::COLORSPACE_CMYK );
	ecrire( $i, $img . "cmjn$k.jpg", 'jpeg' );
	$pool['cmjn'][] = array( $img . "cmjn$k.jpg", 'jpg', 'image/jpeg' );
	$i = image_de_base( 1400, 950, 20 + $k );
	$i->setImageCompression( Imagick::COMPRESSION_LZW );
	ecrire( $i, $img . "planche$k.tif", 'tiff' );
	$pool['tiff'][] = array( $img . "planche$k.tif", 'tif', 'image/tiff' );
	ecrire( image_de_base( 1181, 802, 20 + $k ), $img . "planche$k-hr.jpg", 'jpeg' );
	ecrire( image_de_base( 1000, 679, 20 + $k ), $img . "planche$k-br.jpg", 'jpeg', 75 );
	$i = image_de_base( 1240, 1754, 30 + $k );
	ecrire( $i, $img . "plan$k.pdf", 'pdf' );
	$pool['pdf'][] = array( $img . "plan$k.pdf", 'pdf', 'application/pdf' );
	ecrire( image_de_base( 200, 150, 40 + $k ), $img . "vignette$k.jpg", 'jpeg' );
	$pool['petite'][] = array( $img . "vignette$k.jpg", 'jpg', 'image/jpeg' );
}
ecrire( image_de_base( 8000, 5300, 50 ), $img . 'immense.jpg', 'jpeg', 80 );
$pool['immense'][] = array( $img . 'immense.jpg', 'jpg', 'image/jpeg' );
$pool['exotique'] = array( array( $img . 'rvb1.jpg', 'jpg', 'image/jpeg' ), array( $img . 'rvb2.jpg', 'JPEG', 'image/jpeg' ) );
$i = new Imagick();
$i->newImage( 1200, 900, new ImagickPixel( 'transparent' ) );
$d = new ImagickDraw();
$d->setFillColor( 'rgba(120,20,30,0.7)' );
$d->circle( 600, 450, 600, 100 );
$i->drawImage( $d );
ecrire( $i, $img . 'transparence.png', 'png' );
// Trop lourds : un JPEG valable, puis du remplissage.
foreach ( array( 'lourd42.jpg' => 42, 'lourd70.jpg' => 70 ) as $nom => $mo ) {
	copy( $img . 'rvb3.jpg', $img . $nom );
	$f = fopen( $img . $nom, 'ab' );
	for ( $k = 0; $k < $mo; $k++ ) {
		fwrite( $f, str_repeat( "\0", 1048576 ) );
	}
	fclose( $f );
}

/* ── La matière des notices ─────────────────────────────────────────────── */

function un( $liste ) {
	return $liste[ mt_rand( 0, count( $liste ) - 1 ) ];
}
$communes = array(
	array( 'Caen', 'Calvados' ), array( 'Thue et Mue', 'Calvados' ), array( 'Saint-Martin-de-Boscherville', 'Seine-Maritime' ),
	array( 'Saint-Martin-du-Mont', 'Ain' ), array( 'Saint-Martin-du-Mont', 'Côte-d’Or' ), array( 'Saint-Martin-du-Mont', 'Saône-et-Loire' ),
	array( 'Villeneuve', 'Aveyron' ), array( 'Villeneuve', 'Ain' ), array( 'Évreux', 'Eure' ), array( 'L’Isle-Adam', 'Val-d’Oise' ),
	array( "L'Haÿ-les-Roses", 'Val-de-Marne' ), array( 'Aÿ-Champagne', 'Marne' ), array( 'Œting', 'Moselle' ), array( 'Sainte-Mère-Église', 'Manche' ),
	array( 'Saint-Rémy-de-Provence', 'Bouches-du-Rhône' ), array( 'Châlons-en-Champagne', 'Marne' ), array( 'Y', 'Somme' ),
	array( 'Saint-Germain-en-Laye', 'Yvelines' ), array( 'Béthisy-Saint-Pierre', 'Oise' ), array( 'Ambérieu-en-Bugey', 'Ain' ),
	array( 'Fontevraud-l’Abbaye', 'Maine-et-Loire' ), array( 'Cluny', 'Saône-et-Loire' ), array( 'Perpignan', 'Pyrénées-Orientales' ),
	array( 'Obernai', 'Bas-Rhin' ), array( 'Saint-Denis', 'Seine-Saint-Denis' ), array( 'Saint-Denis', 'La Réunion' ),
	array( 'Castelnau-d’Estrétefonds', 'Haute-Garonne' ), array( 'Prény', 'Meurthe-et-Moselle' ), array( 'Vix', 'Côte-d’Or' ),
);
$prenoms = array( 'Jeanne', 'Jean-Baptiste', 'Marie-Ève', 'Zoë', 'Anaïs', 'Hervé', 'François-Xavier', 'Aïcha', 'Loïc', 'Maëlle', 'Gaël', 'Noémie', 'José', 'Björn', 'Chloé', 'Raphaël' );
$noms    = array( 'de La Rochère', 'Le Goff', 'd’Aubigny', 'Ó Briain', 'Müller-Lefèvre', 'Van der Meersch', 'Nguyễn', 'Łukasiewicz', 'Du Pontavice', 'Saint-Aubert', 'Lefèvre', 'McAllister', 'Ben Saïd', 'Kœnig', 'Peña', 'Delaunay' );
$organismes = array( 'Inrap', 'Service d’archéologie du Calvados', 'Éveha', 'Université de Caen Normandie', 'CNRS, UMR 6273', 'Archeodunum', 'Hadès', 'Association « Les Amis du donjon »', 'Pôle d’archéologie interdépartemental Rhin-Moselle', 'Paléotime' );
$lieux_dits = array( 'Les Grands Champs', 'Château, salle de l’Échiquier', '12, rue des Carmes', 'La Butte aux Moines', 'ZAC de l’Orée', 'Église Saint-Étienne', 'Le Clos d’Aumône', 'Prieuré Sainte-Foy', 'Lœuilly-le-Bas', 'Rue du Four-à-Chaux' );
$phrases = array(
	'Les vestiges mis au jour comprennent un bâtiment sur solins de pierre et plusieurs fosses.',
	'Un fossé comblé de rejets domestiques limite l’occupation au nord.',
	'Le mobilier céramique date l’ensemble du haut Moyen Âge.',
	'La fouille a porté sur une surface de deux hectares, en trois zones distinctes.',
	'Plusieurs silos ont livré des graines carbonisées, en cours d’étude.',
	'Une sépulture isolée, orientée tête à l’ouest, a été reconnue près du mur.',
	'Les maçonneries en moellons calcaires sont liées à un mortier de chaux très résistant.',
	'Deux états successifs se distinguent nettement dans l’élévation du pignon.',
	'L’analyse dendrochronologique des bois conservés reste à conduire.',
	'Le secteur oriental, très arasé, n’a livré que des trous de poteau épars.',
	'On y observe une activité métallurgique attestée par des scories et un foyer.',
	'La stratigraphie montre un abandon progressif, suivi d’une remise en culture.',
);
$speciales = 'Le relevé cite « l’œuvre » de Ægidius, le toponyme Straße, le chercheur Łukasz, la lettre Ω, le mot grec αρχαιολογία et un tesson 🏺 marqué ☩.';

function mots( $html ) {
	$t = html_entity_decode( strip_tags( preg_replace( '#<br\s*/?>|</(?:p|li|h3)>#', ' ', $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return count( preg_split( '/[\s\p{Z}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY ) );
}
function texte( $cible, $nb_figures, $incoherent, $phrases, $speciales ) {
	$h = '<p>Au <span class="na-pc">xii</span><sup>e</sup>' . "\u{00A0}" . 'siècle, le site de la <em>curtis</em> couvre 1' . "\u{202F}" . '200' . "\u{00A0}" . 'mètres carrés. ' . $speciales . '</p>';
	for ( $f = 1; $f <= $nb_figures; $f++ ) {
		$h .= '<p>La disposition des structures est représentée (fig.' . "\u{00A0}" . ( $incoherent ? $f + 3 : $f ) . ').</p>';
	}
	$n = 0;
	while ( mots( $h ) < $cible ) {
		++$n;
		if ( 2 === $n % 6 ) {
			$h .= '<h3>' . un( array( 'Les structures', 'Le mobilier', 'Chronologie', 'Perspectives' ) ) . '</h3>';
		}
		if ( 4 === $n % 6 ) {
			$h .= '<ul><li>une fosse d’extraction&nbsp;;</li><li>un four domestique <em>in situ</em>&nbsp;;</li><li>des trous de poteau.</li></ul>';
		}
		$p = array();
		for ( $k = mt_rand( 2, 5 ); $k > 0 && mots( $h . implode( ' ', $p ) ) < $cible; $k-- ) {
			$p[] = un( $phrases );
		}
		if ( $p ) {
			$h .= '<p>' . implode( ' ', $p ) . '</p>';
		}
	}
	return $h;
}

// Les textes alternatifs : chaque cas dit les avis qu'on attend de lui.
$tetes = array( 'photo' => 'Photographie', 'carte' => 'Carte', 'graphique' => 'Graphique', 'planche' => 'Planche', 'tableau' => 'Tableau' );
$sujets = array( 'un mur en moellons', 'un four circulaire', 'trois sépultures alignées', 'le chevet de l’église', 'une cave voûtée', 'un fossé à fond plat', 'deux bâtiments sur poteaux' );
$points = array( 'vu depuis le nord', 'saisi en lumière rasante', 'pris depuis la tour', 'observé en coupe', 'avec une mire au premier plan' );
$abrev  = array( 'Église du XIIe s. vue du chœur.', 'Mur conservé sur 3 m de haut.', 'Fosse creusée env. un siècle plus tard.', 'Céramique à pâte claire, cf. le lot voisin.', 'Monnaie frappée av. J.-C. et trouvée dans le comblement.', 'Sépulture n° 12 en pleine terre.', 'Silo large de 80 cm au fond plat.', 'Chapiteau sculpté du XIe siècle.' );
$cas_possibles = array( 'bon' => 34, 'long' => 7, 'tres_long' => 4, 'legende' => 6, 'titre' => 4, 'fichier' => 4, 'photo3' => 4, 'image_de' => 5, 'abrev' => 12, 'faux_positif' => 6, 'deja_nature' => 8, 'description' => 9, 'donnees_absentes' => 3 );
function tirer( $poids ) {
	$t = mt_rand( 1, array_sum( $poids ) );
	foreach ( $poids as $k => $p ) {
		$t -= $p;
		if ( $t <= 0 ) {
			return $k;
		}
	}
}

function figure( $n, $f, $type ) {
	global $cas_possibles, $sujets, $points, $abrev, $tetes, $pool;
	$cas = tirer( $cas_possibles );
	if ( 'donnees_absentes' === $cas ) {
		$type = un( array( 'graphique', 'tableau' ) );
	}
	$titre   = un( array( 'Secteur central du chantier', 'Zone orientale en fin d’opération', 'Ensemble des structures relevées', 'Détail du comblement supérieur' ) ) . " ($n-$f)";
	$legende = mt_rand( 0, 2 ) ? '' : 'Relevé réalisé par toute l’équipe de fouille';
	$bon     = ucfirst( un( $sujets ) ) . ', ' . un( $points ) . '.';
	$alt     = $bon;
	$detail  = array();
	$avis    = array();
	$coupe   = false;
	$tete    = isset( $tetes[ $type ] ) ? $tetes[ $type ] : '';
	switch ( $cas ) {
		case 'long':
		case 'tres_long':
			$min = 'long' === $cas ? 170 : 340;
			while ( mb_strlen( $alt ) < $min ) {
				$alt = rtrim( $alt, '.' ) . ', près de ' . un( $sujets ) . ' et à côté de ' . un( $sujets ) . '.';
			}
			if ( 'long' === $cas && mb_strlen( $alt ) > 290 ) {
				$alt = rtrim( mb_substr( $alt, 0, 260 ) ) . '.';
			}
			$avis  = array( 'longueur' );
			$coupe = mb_strlen( $alt ) > 300;
			break;
		case 'legende':
			$legende = 'Les vestiges du bâtiment principal après le décapage complet';
			$alt     = $legende . '.';
			$avis    = array( 'legende' );
			break;
		case 'titre':
			$titre = 'Vue générale des fondations du donjon';
			$alt   = $titre;
			$avis  = array( 'titre' );
			$tete  = 'photo' === $type ? '' : $tete;
			break;
		case 'fichier':
			$alt  = un( array( 'DSC_0042.JPG', 'IMG_20250612_101010', 'plan_masse_final.pdf', 'P1030456.tif' ) );
			$avis = array( 'fichier' );
			break;
		case 'photo3':
			$alt  = un( array( 'Photo 3', 'Image', 'Fig. 2', 'Figure 4' ) );
			$avis = array( 'sans_contenu' );
			$tete = ( 'photo' === $type && 0 === strpos( $alt, 'Photo' ) ) ? '' : $tete;
			break;
		case 'image_de':
			$alt  = 'Image de la tranchée ouverte au pied du rempart.';
			$avis = array( 'debut' );
			break;
		case 'abrev':
			$alt  = un( $abrev );
			$avis = array( 'abreviation' );
			break;
		case 'faux_positif':
			$alt = un( array( 'Les structures de la phase II recoupent le bâtiment IV.', 'Le bâtiment III, au centre, précède la phase I.', 'La salle V communique avec le secteur X.' ) );
			break;
		case 'deja_nature':
			$debuts = array( 'photo' => 'Vue', 'carte' => 'Carte', 'graphique' => 'Diagramme', 'planche' => 'Planche', 'tableau' => 'Tableau', 'plan' => 'Plan', 'autre' => 'Vue' );
			$alt    = $debuts[ $type ] . ' montrant ' . un( $sujets ) . '.';
			$tete   = '';
			break;
		case 'description':
			$alt    = ( 'plan' === $type ? 'Plan. ' : '' ) . $alt;
			$detail = array( 'Au nord, ' . un( $sujets ) . '.', 'Au sud, ' . un( $sujets ), 'Les effectifs sont de douze fosses, huit silos et deux puits.' );
			break;
	}
	// Un « Vue » écrit par le cas « titre » dit déjà la photographie ; les
	// graphiques et tableaux bien décrits portent leurs données.
	if ( in_array( $type, array( 'graphique', 'tableau' ), true ) && empty( $detail ) ) {
		if ( 'donnees_absentes' === $cas ) {
			$avis = array( 'donnees' );
		} elseif ( mt_rand( 0, 1 ) ) {
			$detail = array( 'Céramique : quarante tessons.', 'Faune : douze restes.' );
		} else {
			$avis[] = 'donnees';
		}
	}
	$format = tirer( array( 'jpeg' => 50, 'cmjn' => 8, 'tiff' => 10, 'pdf' => 8, 'immense' => 2, 'petite' => 7, 'exotique' => 8, 'a_part' => 7 ) );
	$fig    = array( 'cas' => $cas, 'type' => $type, 'format' => $format, 'titre' => $titre, 'legende' => $legende,
		'credits' => un( array( 'Cliché J. Martin, Inrap', '© Service départemental', 'DAO M. Le Goff', 'Université de Caen' ) ),
		'alt' => implode( "\n", array_merge( array( $alt ), $detail ) ), 'avis' => $avis, 'coupe' => $coupe,
		'alt_garde' => $coupe ? trim( mb_substr( $alt, 0, 300 ) ) : $alt, 'tete' => $tete, 'detail' => $detail );
	if ( 'a_part' === $format ) {
		return $fig;
	}
	list( $chemin, $ext, $mime ) = un( $pool[ $format ] );
	$nom = 'exotique' === $format
		? un( array( 'Église Saint-Étienne — plan d’ensemble (état 2)', 'relevé façade n°3 & détail [œuvre]', 'Fouille été 2025 ; secteur α' ) ) . ".$ext"
		: "fig-$n-$f.$ext";
	$fig['fichier'] = array( $chemin, $nom, $mime );
	if ( 'tiff' === $format && mt_rand( 0, 1 ) ) {
		$fig['conv'] = str_replace( '.tif', '', $chemin );
	}
	return $fig;
}

// Toutes les combinaisons de cadre et de nature que la page permet.
$operations = array();
$de_type    = array( 'Fouille', 'Étude de bâti', 'Sondage', 'Diagnostic', 'Surveillance de travaux' );
foreach ( $natures as $nature ) {
	if ( in_array( $nature, $de_type, true ) ) {
		foreach ( $cadres as $cadre ) {
			if ( ! ( 'Diagnostic' === $nature && 'Programmée' === $cadre ) ) {
				$operations[] = array( $cadre, array( $nature ) );
			}
		}
	} else {
		$operations[] = array( '', array( $nature ) );
		$operations[] = array( un( $cadres ), array( $nature ) );
	}
}
$operations[] = array( 'Préventive', array( 'Fouille', 'Étude de bâti' ) );
$operations[] = array( 'Programmée', array( 'Sondage', 'Fouille', end( $natures ) ) );

$notices = array();
for ( $n = 1; $n <= 1000; $n++ ) {
	list( $commune, $dep ) = $communes[ ( $n * 7 + mt_rand( 0, 3 ) ) % count( $communes ) ];
	$nb      = tirer( array( 0 => 12, 1 => 40, 2 => 28, 3 => 20 ) );
	$figures = array();
	for ( $f = 1; $f <= $nb; $f++ ) {
		$figures[] = figure( $n, $f, $types_de_figure[ ( $n + $f ) % count( $types_de_figure ) ] );
	}
	$r = $rubriques[ $n % count( $rubriques ) ];
	list( $cadre, $choix ) = $operations[ $n % count( $operations ) ];
	$mots  = mt_rand( 150, 760 );
	$incoh = 0 === mt_rand( 0, 9 );
	$notices[] = array(
		'n' => $n, 'rubrique' => $r, 'matiere' => 0 === strpos( $r, 'V.' ) ? $matieres[ (int) ( $n / 7 ) % 3 ] : '',
		'cadre' => $cadre, 'natures' => $choix, 'commune' => $commune, 'departement' => $dep,
		'lieu_dit' => un( $lieux_dits ) . ', parcelle ' . un( array( 'AB', 'ZC', 'OD' ) ) . ' ' . ( 1000 + $n ),
		'annee' => un( array( '2019', '2023', '2024', '2025', '2026', '2004-2005', '2022-2025' ) ),
		'organisme' => un( $organismes ), 'prenom' => un( $prenoms ), 'nom' => un( $noms ),
		'email' => "resp.c$n@example.invalid", 'texte' => texte( $mots, $nb, $incoh, $phrases, $speciales ),
		'figures' => $figures, 'js' => 0 === $n % 2, 'patriarche' => sprintf( '14 %03d %04d', $n % 900, $n ),
		'plus' => array_filter( array(
			'commune[1]'     => 4 === $n % 9 ? un( array( 'Ifs', 'Cormelles-le-Royal', 'Saint-André-sur-Orne' ) ) : '',
			'renvoi_1'       => 3 === $n % 10 ? $rubriques[ ( $n + 2 ) % count( $rubriques ) ] : '',
			'coresp_prenom'  => 5 === $n % 11 ? un( $prenoms ) : '',
			'coresp_nom'     => 5 === $n % 11 ? un( $noms ) : '',
			'coresp_email'   => 5 === $n % 11 ? "coresp.c$n@example.invalid" : '',
			'coauteur_prenom' => 6 === $n % 13 ? un( $prenoms ) : '',
			'coauteur_nom'   => 6 === $n % 13 ? un( $noms ) : '',
			'coauteur_email' => 6 === $n % 13 ? "coauteur.c$n@example.invalid" : '',
			'deposant_nom'   => 7 === $n % 17 ? un( $noms ) : '',
			'deposant_email' => 7 === $n % 17 ? "deposant.c$n@example.invalid" : '',
			'rapport_lien'   => 2 === $n % 15 ? "https://rapports.example.invalid/$n" : '',
		) ),
	);
}
// Les reprises : un premier envoi refusé, puis le bon.
$k = 0;
foreach ( $notices as $i => $notice ) {
	if ( $i % 40 === 11 && $notice['figures'] ) {
		$notices[ $i ]['avant'] = 'alt_vide';
	} elseif ( $i % 60 === 23 ) {
		$notices[ $i ]['avant']      = 'texte_long';
		$notices[ $i ]['texte_long'] = texte( 900, count( $notice['figures'] ), false, $phrases, $speciales );
	}
}
// Les envois volontairement invalides, sans suite.
$refus = array();
foreach ( array( 'commune' => 3, 'departement' => 2, 'courriel' => 3, 'periode' => 3, 'sujet' => 2, 'cadre_exclu' => 3, 'cadre_seul' => 2,
	'cadre_absent' => 3, 'matiere' => 3, 'texte_vide' => 2, 'png' => 6, 'lourd42' => 4, 'lourd70' => 2, 'piege' => 2, 'trop_de_figures' => 2 ) as $sorte => $combien ) {
	for ( $c = 0; $c < $combien; $c++ ) {
		$refus[] = $sorte;
	}
}
file_put_contents( $sortie . '/plan.json', json_encode( array( 'notices' => $notices, 'refus' => $refus, 'rubriques' => $rubriques ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
$nf = 0;
foreach ( $notices as $notice ) {
	$nf += count( $notice['figures'] );
}
echo count( $notices ), ' notices, ', $nf, ' figures, ', count( $refus ), " envois invalides ; ", count( $operations ), " combinaisons de nature.\n";
