<?php
/**
 * La vérification de la campagne, par « wp eval-file » une fois la file vide :
 * ce qui est en base, ce qui a été « envoyé », ce que le Word dit des images,
 * confronté à ce que le plan attendait. Écrit sa part du rapport dans
 * NA_DOSSIER/verification.md, et les chiffres dans chiffres.json.
 */

require __DIR__ . '/commun.php';
ini_set( 'memory_limit', '-1' );
$dossier = getenv( 'NA_DOSSIER' );
$plan    = json_decode( file_get_contents( $dossier . '/plan.json' ), true );
$envois  = na_lignes( $dossier . '/envois.jsonl' );
$bilans  = json_decode( (string) @file_get_contents( $dossier . '/bilans.json' ), true );
$anomalies = array();
$noter = function ( $famille, $detail ) use ( &$anomalies ) {
	$anomalies[ $famille ][] = $detail;
};
$md      = '';
$chiffres = array();

/* ── Les envois ─────────────────────────────────────────────────────────── */
$attendus = array();
$issues_invalides = array();
$refus_de_notices = array();
$durees = array();
$saisies = array();
foreach ( $envois as $e ) {
	$durees[] = $e['duree'];
	if ( 'invalide' === $e['phase'] ) {
		na_compter( $issues_invalides, $e['defaut'] . ' → ' . $e['issue'] . ( $e['champs'] ? ' (' . $e['champs'] . ')' : '' ) . ' [HTTP ' . $e['code'] . ']' );
		if ( 'acceptee' === $e['issue'] ) {
			$noter( 'Envoi invalide accepté', 'sorte « ' . $e['defaut'] . ' », référence ' . $e['ref'] );
		} elseif ( 'anomalie' === $e['issue'] ) {
			$noter( 'Envoi invalide sans réponse propre', $e['defaut'] . ' : HTTP ' . $e['code'] . ' ' . $e['erreur'] . ' ' . na_ws( $e['extrait'] ) );
		}
	} else {
		if ( 'acceptee' === $e['issue'] ) {
			if ( isset( $attendus[ $e['n'] ] ) ) {
				$noter( 'Notice acceptée deux fois', 'notice ' . $e['n'] );
			}
			$attendus[ $e['n'] ] = $e['ref'];
		} else {
			na_compter( $refus_de_notices, $e['phase'][0] === 's' || 'fil' === $e['phase']
				? 'campagne' . ( $e['defaut'] ? ', ' . $e['defaut'] : '' ) . ' → ' . $e['issue'] . ' ' . $e['champs']
				: $e['phase'] . ' → ' . $e['issue'] . ' ' . $e['champs'] );
			if ( 'anomalie' === $e['issue'] || 'page_illisible' === $e['issue'] ) {
				$noter( 'Envoi sans réponse lisible', 'notice ' . $e['n'] . ' : HTTP ' . $e['code'] . ' ' . $e['erreur'] . ' ' . na_ws( isset( $e['extrait'] ) ? $e['extrait'] : '' ) );
			}
		}
	}
	if ( isset( $e['saisie'] ) ) {
		na_compter( $saisies, $e['defaut'] . ( $e['saisie'] ? ' : saisie rendue' : ' : saisie perdue' ) );
		if ( ! $e['saisie'] ) {
			$noter( 'Saisie non rendue après un refus', 'notice ' . $e['n'] . ', défaut « ' . $e['defaut'] . ' », réponse ' . $e['issue'] );
		}
	}
}
sort( $durees );
$pc = function ( $p ) use ( $durees ) {
	return $durees ? $durees[ min( count( $durees ) - 1, (int) ( $p * count( $durees ) ) ) ] : 0;
};
$chiffres['envois']   = count( $envois );
if ( isset( $bilans['plafonds'] ) ) {
	$passes = isset( $bilans['plafonds']['issues']['acceptee'] ) ? $bilans['plafonds']['issues']['acceptee'] : 0;
	$compte = isset( $bilans['compteur'] ) ? $bilans['compteur'] : '?';
	$chiffres['plafond_global'] = array( 'acceptes' => $passes, 'compteur' => $compte );
	// Le plugin lit le compteur avant le dépôt et l'augmente après : autant
	// de dépôts que de processus PHP (cinq) peuvent passer ensemble au seuil.
	// Au-delà, ou un compteur qui ne dit pas le nombre de dépôts acceptés,
	// c'est un défaut.
	if ( $passes > 105 || (string) $passes !== (string) $compte ) {
		$noter( 'Plafond de cent dépôts par heure non tenu en envois simultanés', $passes . ' dépôts acceptés en ' . $bilans['plafonds']['duree'] . ' s, plafonds en place (cinq de plus au plus sont admis) ; le compteur de la revue marquait ensuite ' . $compte . '. Reproduire : cent dix envois à la même seconde, adresses IP et électroniques distinctes (première salve de deposer.php).' );
	}
}
$chiffres['acceptees'] = count( $attendus );
// Toute notice valable finit reçue, reprises comprises : une campagne qui
// n'en reçoit qu'une partie n'a rien éprouvé du reste, et le disait sans
// écart.
if ( count( $attendus ) < count( $plan['notices'] ) ) {
	$noter( 'Notices valables jamais reçues', count( $attendus ) . ' reçues sur ' . count( $plan['notices'] ) . ' composées ; issues des envois : ' . json_encode( array_map( function ( $b ) { return isset( $b['issues'] ) ? $b['issues'] : $b; }, array_intersect_key( (array) $bilans, array_flip( array( 'plafonds', 'campagne', 'reprises' ) ) ) ), JSON_UNESCAPED_UNICODE ) . '.' );
}
$md .= "## Les dépôts\n\n" . count( $envois ) . ' envois ; **' . count( $attendus ) . " notices acceptées** sur 1000 composées.\n";
$md .= 'Temps de réponse d’un envoi : médiane ' . $pc( 0.5 ) . ' s, 95 % sous ' . $pc( 0.95 ) . ' s, maximum ' . $pc( 0.9999 ) . " s (les salves font attendre leur tour devant cinq processus).\n\n";
foreach ( array( 'plafonds' => 'Cent dix à la même seconde, plafonds du plugin en place', 'campagne' => 'Campagne, plafonds levés', 'reprises' => 'Reprises des refusés' ) as $k => $nom ) {
	if ( isset( $bilans[ $k ] ) ) {
		$md .= '- ' . $nom . ' : ' . $bilans[ $k ]['envois'] . ' envois en ' . $bilans[ $k ]['duree'] . ' s — ' . json_encode( $bilans[ $k ]['issues'] ) . "\n";
		$chiffres[ 'bilan_' . $k ] = $bilans[ $k ];
	}
}
if ( isset( $bilans['salves'] ) ) {
	$md .= '- ' . $bilans['salves'] . " salves de vingt à cinquante envois simultanés.\n";
}
ksort( $issues_invalides );
ksort( $refus_de_notices );
$md .= "\n### Envois volontairement invalides\n\n" . na_tableau( array( 'sorte → réponse', 'nombre' ), array_map( null, array_keys( $issues_invalides ), array_values( $issues_invalides ) ) );
$md .= "### Refus de notices valables ou à reprendre\n\n" . na_tableau( array( 'envoi → réponse', 'nombre' ), array_map( null, array_keys( $refus_de_notices ), array_values( $refus_de_notices ) ) );
$md .= "### La saisie rendue après un refus\n\n" . na_tableau( array( 'cas', 'nombre' ), array_map( null, array_keys( $saisies ), array_values( $saisies ) ) );

/* ── La base et les courriels ───────────────────────────────────────────── */
$ids = get_posts( array( 'post_type' => Notice_Archeomed_File::CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
$par_n = array();
$etats = array();
$refs  = array();
foreach ( $ids as $id ) {
	$d = get_post_meta( $id, '_na_donnees', true );
	na_compter( $etats, (string) get_post_meta( $id, '_na_etat', true ) );
	$refs[ $id ] = (string) get_post_meta( $id, '_na_reference', true );
	if ( preg_match( '/\.c(\d+)@/', isset( $d['resp_email'] ) ? $d['resp_email'] : '', $m ) ) {
		if ( isset( $par_n[ $m[1] ] ) ) {
			$noter( 'Notice en double en base', 'notice ' . $m[1] . ' : fiches ' . $par_n[ $m[1] ] . ' et ' . $id );
		}
		$par_n[ $m[1] ] = $id;
	}
}
if ( count( array_unique( $refs ) ) !== count( $ids ) || in_array( '', $refs, true ) ) {
	$noter( 'Références manquantes ou répétées', ( count( $ids ) - count( array_unique( $refs ) ) ) . ' répétitions' );
}
foreach ( $attendus as $n => $ref ) {
	if ( ! isset( $par_n[ $n ] ) ) {
		$noter( 'Notice acceptée absente de la base', 'notice ' . $n . ', référence ' . $ref );
	} elseif ( $refs[ $par_n[ $n ] ] !== $ref ) {
		$noter( 'Référence affichée différente de la fiche', 'notice ' . $n . ' : ' . $ref . ' / ' . $refs[ $par_n[ $n ] ] );
	}
}
foreach ( $par_n as $n => $id ) {
	if ( ! isset( $attendus[ $n ] ) ) {
		$noter( 'Notice en base sans acceptation reçue', 'notice ' . $n . ', fiche ' . $id );
	}
}
foreach ( $etats as $etat => $c ) {
	if ( 'envoyee' !== $etat ) {
		$noter( 'Notices non expédiées', $c . ' dans l’état « ' . $etat . ' »' );
	}
}
$courriels = na_lignes( '/tmp/courriels.jsonl' );
$a_la_redaction = array();
$sortes = array();
$hors   = array();
foreach ( $courriels as $c ) {
	foreach ( explode( ',', $c['vers'] ) as $vers ) {
		if ( ! preg_match( '/@example\.invalid>?\s*$/', trim( $vers ) ) ) {
			$hors[] = $vers;
		}
	}
	na_compter( $sortes, preg_replace( array( '/réf\. [A-Z0-9]{6}.*/u', '/ : .*/u', '/\d+/' ), array( 'réf. …', ' : …', 'N' ), $c['objet'] ) );
	if ( false !== strpos( $c['vers'], 'redaction@' ) && 0 !== strpos( $c['objet'], 'ATTENTION' ) && preg_match( '/réf\. ([A-Z0-9]{6})/u', $c['objet'], $m ) ) {
		na_compter( $a_la_redaction, $m[1] );
	}
}
foreach ( $refs as $id => $ref ) {
	$fois = isset( $a_la_redaction[ $ref ] ) ? $a_la_redaction[ $ref ] : 0;
	if ( 1 !== $fois ) {
		$noter( 'Expédition à la rédaction non unique', 'fiche ' . $id . ', réf. ' . $ref . ' : ' . $fois . ' fois' );
	}
}
if ( $hors ) {
	$noter( 'Adresse hors example.invalid', implode( ', ', array_slice( array_unique( $hors ), 0, 10 ) ) );
}
arsort( $sortes );
$chiffres['fiches'] = count( $ids );
$chiffres['etats']  = $etats;
$chiffres['courriels_interceptes'] = count( $courriels );
$md .= "## La file et les courriels\n\n" . count( $ids ) . ' fiches en base, états : ' . json_encode( $etats ) . ' ; ' . count( array_unique( $refs ) ) . " références distinctes.\n";
$md .= count( $courriels ) . ' courriels interceptés (aucun parti), dont ' . count( $a_la_redaction ) . " références distinctes adressées à la rédaction.\n\n";
$md .= na_tableau( array( 'objet (réduit)', 'nombre' ), array_map( null, array_keys( array_slice( $sortes, 0, 15, true ) ), array_values( array_slice( $sortes, 0, 15, true ) ) ) );

/* ── Les avis, l'accessibilité, le Word ─────────────────────────────────── */
$marques = array(
	'longueur' => 'caractères, pour', 'fichier' => 'est un nom de fichier', 'sans_contenu' => 'ne dit pas ce qu’on voit',
	'titre' => 'reprend sa légende', 'legende' => 'reprend le complément de légende', 'debut' => 'que le lecteur d’écran annonce déjà',
	'abreviation' => 'la synthèse vocale lit mal', 'donnees' => 'ne se lit pas à l’écoute', 'couleur' => 'seule couleur',
);
$cas_total = array();
$cas_justes = array();
$genres = array();
$etat_a11y = array();
$descr = array( 'word_lus' => 0, 'word_absents' => 0, 'attendus' => 0, 'justes' => 0 );
$figures_total = 0;
$formats = array();
$rubriques = array();
$sentinelles = array( 'αρχαιολογία', '🏺', 'Łukasz', 'Straße', 'œuvre', 'Ω', '☩', 'Ægidius', 'na-pc', '<sup>' );
foreach ( $plan['notices'] as $x ) {
	$n = $x['n'];
	if ( ! isset( $par_n[ $n ] ) ) {
		continue;
	}
	$id = $par_n[ $n ];
	$d  = get_post_meta( $id, '_na_donnees', true );
	na_compter( $rubriques, $x['rubrique'] );
	foreach ( array( 'departement' => 'departement', 'lieu_dit' => 'lieu_dit', 'annee' => 'annee', 'nom' => 'resp_nom', 'prenom' => 'resp_prenom', 'commune' => 'commune' ) as $de => $vers ) {
		if ( na_ws( $x[ $de ] ) !== na_ws( $d[ $vers ] ) ) {
			$noter( 'Champ modifié à l’enregistrement (' . $vers . ')', 'notice ' . $n . ' : « ' . $x[ $de ] . ' » → « ' . $d[ $vers ] . ' »' );
		}
	}
	$texte = html_entity_decode( $d['texte_notice'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	foreach ( $sentinelles as $s ) {
		if ( false === strpos( $texte, $s ) ) {
			$noter( 'Caractère ou mise en forme perdus (' . $s . ')', 'notice ' . $n );
		}
	}
	$avis = isset( $d['avis'] ) ? (array) $d['avis'] : array();
	foreach ( $avis as $a ) {
		na_compter( $genres, mb_substr( preg_replace( array( '/«[^»]*»/u', '/\d+/' ), array( '«…»', 'N' ), $a ), 0, 110 ) );
	}
	$items = array();
	foreach ( (array) ( isset( $d['illustrations'] ) ? $d['illustrations'] : array() ) as $item ) {
		$items[ (int) $item['rang'] ] = $item;
	}
	if ( count( $items ) !== count( $x['figures'] ) ) {
		$noter( 'Nombre de figures différent', 'notice ' . $n . ' : ' . count( $x['figures'] ) . ' déposées, ' . count( $items ) . ' gardées' );
	}
	$descr_attendus = array();
	foreach ( $x['figures'] as $i => $f ) {
		$rang = $i + 1;
		++$figures_total;
		na_compter( $formats, $f['format'] );
		$item = isset( $items[ $rang ] ) ? $items[ $rang ] : array();
		$num  = Notice_Archeomed_Normes::numero_de_figure( $rang );
		$vus  = array();
		$coupe = false;
		foreach ( $avis as $a ) {
			if ( 0 === strpos( $a, $num . "\u{00A0}:" ) || 0 === strpos( $a, $num . ' :' ) ) {
				foreach ( $marques as $cle => $marque ) {
					if ( false !== strpos( $a, $marque ) ) {
						$vus[ $cle ] = true;
					}
				}
			}
			$coupe = $coupe || ( false !== strpos( $a, 'Coupé au dépôt' ) && false !== strpos( $a, 'texte alternatif de la fig. ' . $rang ) );
		}
		$vus = array_keys( $vus );
		$veut = array_values( array_unique( $f['avis'] ) );
		sort( $vus );
		sort( $veut );
		na_compter( $cas_total, $f['cas'] );
		if ( $vus === $veut && $coupe === $f['coupe'] ) {
			na_compter( $cas_justes, $f['cas'] );
		} else {
			$noter( 'Avis inattendus, cas « ' . $f['cas'] . ' »', 'notice ' . $n . ' fig. ' . $rang . ' (' . $f['type'] . '), texte « ' . mb_substr( na_ws( $f['alt'] ), 0, 160 ) . ' » : attendu [' . implode( ',', $veut ) . ( $f['coupe'] ? ',coupe' : '' ) . '], obtenu [' . implode( ',', $vus ) . ( $coupe ? ',coupe' : '' ) . ']' );
		}
		$etat = Notice_Archeomed_Controles::etat_d_accessibilite( $item );
		na_compter( $etat_a11y, $etat['etat'] );
		if ( $etat['etat'] !== ( $veut ? 'a_verifier' : 'ok' ) ) {
			$noter( 'État d’accessibilité inattendu', 'notice ' . $n . ' fig. ' . $rang . ' (' . $f['cas'] . ') : ' . $etat['etat'] . ' — ' . implode( ' ; ', $etat['raisons'] ) );
		}
		$alt = isset( $item['alt'] ) ? $item['alt'] : '';
		if ( na_ws( $alt ) !== na_ws( $f['alt_garde'] ) ) {
			$noter( 'Texte alternatif modifié', 'notice ' . $n . ' fig. ' . $rang . ' : « ' . $f['alt_garde'] . ' » → « ' . $alt . ' »' );
		}
		if ( na_ws( isset( $item['description'] ) ? $item['description'] : '' ) !== na_ws( implode( ' ', $f['detail'] ) ) ) {
			$noter( 'Description détaillée modifiée', 'notice ' . $n . ' fig. ' . $rang );
		}
		if ( 'a_part' !== $f['format'] ) {
			$m = array_merge( $f['tete'] ? array( $f['tete'] . '.' ) : array(), array( $f['alt_garde'] ), $f['detail'] );
			foreach ( $m as $k => $morceau ) {
				if ( $k < count( $m ) - 1 && ! preg_match( '/[.!?…:;]$/u', $morceau ) ) {
					$m[ $k ] .= '.';
				}
			}
			$descr_attendus[] = array( na_ws( implode( ' ', $m ) ), $f['format'], $rang, $f['cas'] );
		}
	}
	// Le Word que la rédaction a reçu.
	$docx = '/tmp/na-docx/' . $refs[ $id ] . '.docx';
	if ( ! is_file( $docx ) ) {
		++$descr['word_absents'];
		if ( $descr['word_absents'] <= 20 ) {
			$noter( 'Pas de Word joint au courriel de la rédaction', 'notice ' . $n . ', réf. ' . $refs[ $id ] . ', formats : ' . implode( ',', array_column( $x['figures'], 'format' ) ) );
		}
		continue;
	}
	++$descr['word_lus'];
	$zip = new ZipArchive();
	$zip->open( $docx );
	$xml = (string) $zip->getFromName( 'word/document.xml' );
	$zip->close();
	// Un élément sans enfant hors espace de noms vaut « faux » : comparer.
	if ( false === @simplexml_load_string( $xml ) ) {
		$noter( 'Word au XML mal formé', 'notice ' . $n . ', réf. ' . $refs[ $id ] );
	}
	preg_match_all( '/<wp:docPr [^>]*descr="([^"]*)"/', $xml, $m );
	$vus = array_map( function ( $v ) {
		return na_ws( html_entity_decode( $v, ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
	}, $m[1] );
	foreach ( $descr_attendus as $a ) {
		++$descr['attendus'];
		$k = array_search( $a[0], $vus, true );
		if ( false === $k ) {
			$noter( 'Texte de remplacement absent ou différent (' . $a[1] . ')', 'notice ' . $n . ' fig. ' . $a[2] . ' (' . $a[3] . '), réf. ' . $refs[ $id ] . ' : attendu « ' . mb_substr( $a[0], 0, 200 ) . ' » ; au Word : ' . mb_substr( implode( ' // ', $vus ), 0, 300 ) );
		} else {
			++$descr['justes'];
			unset( $vus[ $k ] );
		}
	}
}
$chiffres['figures'] = $figures_total;
$chiffres['word']    = $descr;
$md .= "## Les figures et leur accessibilité\n\n" . $figures_total . ' figures gardées en base. Formats déposés : ' . json_encode( $formats ) . ".\n\n";
$lignes = array();
foreach ( $cas_total as $cas => $c ) {
	$lignes[] = array( $cas, $c, isset( $cas_justes[ $cas ] ) ? $cas_justes[ $cas ] : 0 );
}
$md .= "### Avis attendus pour chaque cas de texte alternatif\n\n" . na_tableau( array( 'cas', 'figures', 'avis exactement attendus' ), $lignes );
$md .= 'État d’accessibilité des figures : ' . json_encode( $etat_a11y ) . ".\n\n";
$md .= 'Word joint au courriel de la rédaction : ' . $descr['word_lus'] . ' lus, ' . $descr['word_absents'] . ' absents. Texte de remplacement (`descr`) : **' . $descr['justes'] . ' conformes sur ' . $descr['attendus'] . "** attendus.\n\n";
arsort( $genres );
$md .= "### Avis « À vérifier » rangés avec les notices, par genre\n\n" . na_tableau( array( 'avis (réduit)', 'nombre' ), array_map( null, array_keys( array_slice( $genres, 0, 45, true ) ), array_values( array_slice( $genres, 0, 45, true ) ) ) );
ksort( $rubriques );
$md .= "### Notices par rubrique\n\n" . na_tableau( array( 'rubrique', 'notices' ), array_map( null, array_keys( $rubriques ), array_values( $rubriques ) ) );

/* ── Les fiches, dans l'administration ──────────────────────────────────── */
$options = get_option( 'notice_archeomed_options' );
$chiffres['sdrive_attente'] = Notice_Archeomed_Rangement::en_attente();
$md .= 'Notices encore à ranger sur le faux sDrive : ' . $chiffres['sdrive_attente'] . ".\n\n";

file_put_contents( $dossier . '/verification.md', $md );
file_put_contents( $dossier . '/chiffres.json', json_encode( $chiffres, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
file_put_contents( $dossier . '/anomalies.json', json_encode( $anomalies, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) );
echo json_encode( $chiffres, JSON_UNESCAPED_UNICODE ), "\n";
foreach ( $anomalies as $f => $l ) {
	echo $f, ' : ', count( $l ), ' — ', $l[0], "\n";
}
