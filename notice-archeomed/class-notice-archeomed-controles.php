<?php
/**
 * Ce qu'une notice laisse voir à qui la relit, avant qu'on la relise.
 *
 * Un texte coupé au collage, une figure appelée qui n'est pas jointe, une
 * photographie trop petite pour la page, « XIIème » : la rédaction le trouvait
 * à la relecture, notice par notice, et devait écrire à l'auteur. Ces
 * contrôles le disent au dépôt.
 *
 * Ce sont des avis, jamais des refus : une notice ne se perd pas parce qu'un
 * contrôle se trompe, et un renvoi aux figures du rapport — « rapport,
 * fig. 12 » — ressemble à s'y méprendre à un appel manqué. On avertit, on ne
 * bloque pas.
 *
 * @package notice-archeomed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notice_Archeomed_Controles {

	/** Ce qui clôt un paragraphe. */
	const PONCTUATION_FINALE = '.!?…:;';

	/** Ce qui peut suivre le point : guillemets, parenthèses, espaces. */
	const FERMANTS = "»\"'’”)] \u{00A0}\u{202F}\u{2009}\u{2007}\u{2008}\u{200A}\u{2002}\u{2003}\u{2005}";

	/**
	 * La longueur au-delà de laquelle un texte alternatif se coupe — trois
	 * cents caractères, règle de la rédaction —, la coupe se nommant dans les
	 * avis comme pour les autres champs. Le formulaire ne laisse pas taper
	 * au-delà. Le seuil de l'avis, lui, se règle dans les normes
	 * (« alt_conseille », cent cinquante par défaut) : voir alt_conseille().
	 */
	const ALT_MAX = 300;

	/**
	 * En deçà de ce nombre de mots, un paragraphe qui ne finit pas par une
	 * ponctuation n'est pas pris pour un texte tronqué : c'est un intertitre
	 * posé sans le bouton T1, une liste tapée sans ses puces, une cellule de tableau, un
	 * libellé. L'avis le dit autrement, et réunit les lignes courtes qui se
	 * suivent : une liste collée ne donne qu'un avis.
	 */
	const PARAGRAPHE_COURT = 8;

	/**
	 * Ce qui ne dit rien de l'image, seul ou suivi d'un numéro : « Image »,
	 * « Photo 3 », « Fig. 2 ». Le lecteur d'écran annonce déjà une image.
	 * Liste de la rédaction.
	 */
	const MOTS_SANS_CONTENU = array( 'image', 'figure', 'fig', 'photo', 'photographie', 'illustration', 'dessin', 'plan' );

	/**
	 * La nature d'une figure, que l'auteur choisit : elle décide de ce qu'on
	 * lui demande pour la rendre accessible. Une photographie se décrit en
	 * une phrase ; un graphique ou un tableau en image se lisent par leurs
	 * données, qu'il faut donner en texte.
	 */
	const TYPES_DE_FIGURE = array(
		'photo'     => 'Photographie',
		'plan'      => 'Plan, relevé ou dessin',
		'carte'     => 'Carte',
		'graphique' => 'Graphique ou diagramme',
		'planche'   => 'Planche',
		'tableau'   => 'Tableau en image',
		'autre'     => 'Autre',
	);

	/** Chaque nature dans une phrase d'avis : « figure de type {mot} ». */
	const TYPES_MOTS = array(
		'photo' => 'photographie', 'plan' => 'plan', 'carte' => 'carte', 'graphique' => 'graphique',
		'planche' => 'planche', 'tableau' => 'tableau en image', 'autre' => 'autre figure',
	);

	/** Celles qu'on ne comprend que par leurs données : un équivalent en texte est demandé. */
	const TYPES_AVEC_DONNEES = array( 'graphique', 'tableau' );

	/** Les extensions d'un nom de fichier d'image, celles du dépôt comprises. */
	const EXTENSIONS_D_IMAGE = array( 'jpg', 'jpeg', 'jpe', 'png', 'tif', 'tiff', 'gif', 'bmp', 'webp', 'heic', 'heif', 'svg', 'pdf', 'psd', 'jp2', 'dng', 'cr2', 'nef', 'raw' );

	/**
	 * « Presque identique » : le texte le plus court en contient au moins
	 * tant de mots pour que « l'un contient l'autre » compte, et deux textes
	 * partagent au moins cette part de leurs mots (coefficient de Dice sur
	 * les mots distincts). [HYPOTHÈSE] Seuils choisis pour qu'un texte
	 * alternatif de deux mots pris dans une longue légende — « fossé » — ne
	 * déclenche rien, et qu'une légende reprise à un mot près le fasse.
	 */
	const REPRISE_MOTS_MIN = 3;
	const REPRISE_DICE     = 0.8;

	/**
	 * Les lettres d'un mot, pour PHP comme pour le navigateur — qui ne lit
	 * pas toujours « \p{L} » : un sigle ne se reconnaît pas au milieu d'un
	 * mot.
	 */
	const LETTRES = 'A-Za-z0-9À-ÖØ-öø-ÿŒœ';

	/** Les mots que la comparaison du développement d'un sigle ignore : les articles. */
	const MOTS_VIDES_DES_SIGLES = array( 'le', 'la', 'les', 'l', 'un', 'une', 'des', 'du', 'de', 'd' );

	/**
	 * La longueur au-delà de laquelle la description détaillée d'une figure
	 * se coupe, la coupe se nommant dans les avis. Règle de la rédaction.
	 */
	const DESCRIPTION_MAX = 2000;

	/**
	 * Les débuts qu'un texte alternatif n'a pas à prendre : le lecteur
	 * d'écran annonce déjà une image. « de » est un mot entier : « Image
	 * depuis le nord » n'est pas visé.
	 */
	const ALT_DEBUTS = '/(*UCP)^(?:image|photo|photographie|illustration)\s+(?:(?:de|du|des)(?=\s|$)|d[’\'])/iu';

	/**
	 * Une information portée par la seule couleur : « en rouge », « zones
	 * vertes ». [HYPOTHÈSE] La liste des couleurs et des mots qu'elles
	 * qualifient est une heuristique : elle avertit, elle ne refuse rien.
	 */
	const COULEUR_SEULE = '/(*UCP)\b(?:en\s+(?:rouge|bleu|vert|jaune|orange|violet|rose|gris|noir|blanc)\b|(?:zones?|traits?|points?|tracés?|surfaces?|aplats?|hachures?|parties?|cercles?|flèches?|lignes?|contours?|plages?|secteurs?)\s+(?:rouges?|bleue?s?|verte?s?|jaunes?|oranges?|violette?s?|roses?|grise?s?|noire?s?|blanche?s?)\b)/iu';

	/**
	 * Le mot qui ouvre le texte de remplacement d'une figure, selon sa
	 * nature, et les débuts qui le disent déjà : on n'écrit pas
	 * « Photographie. Vue depuis le sud ». Le guide d'écriture des textes
	 * alternatifs de la pépinière DeVisu fait commencer chaque texte par la
	 * nature du document. Rien pour « plan » : la nature mêle plan, relevé et
	 * dessin, et l'on ne sait pas lequel — l'aide demande à l'auteur de le
	 * dire. Rien non plus pour « autre ». Les débuts se comparent pliés, au
	 * pluriel près.
	 */
	const NATURES_EN_TETE = array(
		'photo'     => array( 'Photographie', array( 'photo', 'photographie', 'cliche', 'vue', 'prise de vue' ) ),
		'carte'     => array( 'Carte', array( 'carte' ) ),
		'graphique' => array( 'Graphique', array( 'graphique', 'diagramme', 'histogramme', 'courbe' ) ),
		'planche'   => array( 'Planche', array( 'planche' ) ),
		'tableau'   => array( 'Tableau', array( 'tableau' ) ),
	);

	/**
	 * Les ordinaux en toutes lettres, pour dire un siècle : la synthèse
	 * vocale lit « XIIe » de travers, « douzième » jamais. Au-delà du
	 * vingt et unième, un chiffre romain n'est pas un siècle.
	 */
	const ORDINAUX = array(
		1 => 'premier', 2 => 'deuxième', 3 => 'troisième', 4 => 'quatrième', 5 => 'cinquième', 6 => 'sixième',
		7 => 'septième', 8 => 'huitième', 9 => 'neuvième', 10 => 'dixième', 11 => 'onzième', 12 => 'douzième',
		13 => 'treizième', 14 => 'quatorzième', 15 => 'quinzième', 16 => 'seizième', 17 => 'dix-septième',
		18 => 'dix-huitième', 19 => 'dix-neuvième', 20 => 'vingtième', 21 => 'vingt et unième',
	);

	/** Les nombres entiers qu'un avis propose d'écrire en lettres : « trois mètres ». Au-delà, le chiffre reste. */
	const CARDINAUX = array(
		'zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
		'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf', 'vingt',
	);

	/** Les unités qu'on abrège après un nombre, au singulier puis au pluriel. */
	const UNITES = array(
		'mm' => array( 'millimètre', 'millimètres' ),
		'cm' => array( 'centimètre', 'centimètres' ),
		'km' => array( 'kilomètre', 'kilomètres' ),
		'm²' => array( 'mètre carré', 'mètres carrés' ),
		'm2' => array( 'mètre carré', 'mètres carrés' ),
		'm³' => array( 'mètre cube', 'mètres cubes' ),
		'm3' => array( 'mètre cube', 'mètres cubes' ),
		'ha' => array( 'hectare', 'hectares' ),
		'kg' => array( 'kilogramme', 'kilogrammes' ),
		'm'  => array( 'mètre', 'mètres' ),
		'g'  => array( 'gramme', 'grammes' ),
	);

	/**
	 * Les abréviations à point que la synthèse vocale lit mal, et le mot
	 * plein qu'on propose. Le motif dit la forme seule ; « drapeaux » vaut
	 * « i » quand la casse ne compte pas. « vol. », « p. », « no », « long. »
	 * et « haut. » ne comptent que devant un nombre : « un vol. », « le mur
	 * est long. » sont des mots. « ap. J.-C. » l'emporte sur « ap. », plus
	 * court, qui commence au même endroit.
	 */
	const ABREVIATIONS_A_POINT = array(
		array( 'av\.{b}*J\.-C\.', 'avant Jésus-Christ' ),
		array( 'apr?\.{b}*J\.-C\.', 'après Jésus-Christ' ),
		array( 'c\.-à-d\.', 'c’est-à-dire' ),
		array( 'env\.', 'environ' ),
		array( 'cf\.', 'voir' ),
		array( 'ca\.', 'vers' ),
		array( 'etc\.', 'et cætera' ),
		array( 'figs?\.', 'figure' ),
		array( 'ills?\.', 'illustration' ),
		array( 'vol\.(?={b}*[0-9])', 'volume' ),
		array( 'pp?\.(?={b}*[0-9])', 'page' ),
		array( 'n[°º]s?', 'numéro' ),
		array( 'no\.?(?={b}*[0-9])', 'numéro' ),
		array( 'ap\.', 'après' ),
		array( 'max\.', 'maximum' ),
		array( 'min\.', 'minimum' ),
		array( 'diam\.', 'diamètre' ),
		array( 'ép\.', 'épaisseur' ),
		array( 'larg\.', 'largeur' ),
		array( 'long\.(?={b}*:?{b}*[0-9])', 'longueur' ),
		array( 'haut\.(?={b}*:?{b}*[0-9])', 'hauteur' ),
	);

	/** Au plus tant d'abréviations citées par figure : l'avis ne doit pas noyer le reste. */
	const ABREVIATIONS_MAX = 3;

	/**
	 * Les pixels qu'il faut pour la norme des photographies, petit côté puis
	 * grand côté. La norme se règle avec les autres, dans les normes
	 * éditoriales : l'aide du formulaire et ce contrôle la lisent au même
	 * endroit.
	 */
	public static function pixels_de_la_norme() {
		return Notice_Archeomed_Normes::pixels_des_photographies();
	}

	/**
	 * Tous les avis d'une saisie, en phrases prêtes à lire.
	 */
	public static function avis( $d ) {
		$avis = array();
		$paragraphes = self::paragraphes( isset( $d['texte_notice'] ) ? $d['texte_notice'] : '' );
		$figures     = isset( $d['illustrations'] ) ? (array) $d['illustrations'] : array();
		// Chaque famille d'avis se donne ou non, selon les normes de la revue.
		$familles = array(
			// Un intertitre ne prend pas de point final : l'avis porte au
			// contraire sur celui qui en a un. Un élément de liste n'en prend
			// pas davantage.
			'ponctuation'      => function () use ( $d ) {
				$texte = isset( $d['texte_notice'] ) ? (string) $d['texte_notice'] : '';
				return array_merge(
					self::ponctuation_finale( self::paragraphes( preg_replace( '#<h([1-6])\b[^>]*>.*?</h\1\s*>|<li\b[^>]*>.*?</li\s*>#is', '', $texte ) ) ),
					self::intertitres_ponctues( $texte )
				);
			},
			'figures_appelees' => function () use ( $paragraphes, $figures ) {
				return array_merge(
					self::appels_de_figure( implode( "\n", $paragraphes ), count( $figures ) ),
					self::appels_mal_ecrits( $paragraphes )
				);
			},
			'ordinaux'         => function () use ( $paragraphes ) {
				return self::ordinaux_fautifs( $paragraphes );
			},
			'annees_espacees'  => function () use ( $paragraphes ) {
				return self::dates_espacees( $paragraphes );
			},
			'personnes'        => function () use ( $d ) {
				return self::personnes( $d );
			},
			'prenoms'          => function () use ( $d ) {
				return self::prenoms( $d );
			},
			'sigles'           => function () use ( $paragraphes ) {
				$sigles = self::sigles_de_la_norme();
				return array_merge( self::sigles_non_developpes( $paragraphes, $sigles ), self::sigles_mal_ecrits( $paragraphes, $sigles ) );
			},
		);
		foreach ( $familles as $famille => $calcul ) {
			if ( Notice_Archeomed_Normes::avis_actif( $famille ) ) {
				$avis = array_merge( $avis, $calcul() );
			}
		}
		$avis = array_merge( $avis, self::figures( $figures ) );
		$avis = array_merge( $avis, self::appels_de_note( isset( $d['texte_notice'] ) ? $d['texte_notice'] : '' ) );
		return array_values( array_unique( $avis ) );
	}

	/**
	 * Des appels de note sans leur note.
	 *
	 * Le formulaire ne reçoit pas de notes de bas de page : collée depuis
	 * Word, une note laisse son appel — en exposant, ou « [1] » — et son
	 * texte se perd, ou passe dans le corps. Rien ne le disait. Un exposant
	 * qui suit « m » est une unité (m², cm³) et non un appel.
	 */
	public static function appels_de_note( $html ) {
		$html   = (string) $html;
		$appels = array();
		if ( preg_match_all( '#(?<![mM])<sup>\s*(\d{1,3})\s*</sup>#u', $html, $m ) ) {
			$appels = array_merge( $appels, $m[1] );
		}
		$texte = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( preg_match_all( '#\[(\d{1,3})\]#u', $texte, $m ) ) {
			$appels = array_merge( $appels, $m[1] );
		}
		$appels = array_values( array_unique( $appels ) );
		if ( empty( $appels ) ) {
			return array();
		}
		return array( sprintf( 'Le texte porte %1$s (%2$s) sans le texte des notes, que le formulaire ne reçoit pas'
			. "\u{00A0}: voir avec l’auteur s’il faut les reprendre.",
			count( $appels ) > 1 ? 'des appels de note' : 'un appel de note',
			implode( ', ', array_map( function ( $n ) {
				return "«\u{00A0}" . $n . "\u{00A0}»";
			}, $appels ) ) ) );
	}

	/**
	 * Le texte de la notice en paragraphes de texte simple.
	 */
	public static function paragraphes( $html ) {
		$html = preg_replace( '#</(p|li|h[1-6]|blockquote|div)\s*>|<br\s*/?>#i', "\n", (string) $html );
		$texte = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$out   = array();
		foreach ( preg_split( '/\n+/u', $texte ) as $ligne ) {
			$ligne = trim( $ligne );
			if ( '' !== $ligne ) {
				$out[] = $ligne;
			}
		}
		return $out;
	}

	/**
	 * Un paragraphe qui ne finit par aucune ponctuation : presque toujours
	 * une phrase tronquée au collage. Et, cas à part, le paragraphe coupé en
	 * deux, dont la suite reprend en bas de casse — un retour de trop, venu
	 * d'un PDF de rapport. Proposer d'y « ajouter le point » écrirait « au
	 * contraire,. » : on le nomme donc autrement. Les lignes courtes
	 * (PARAGRAPHE_COURT) ont leur propre avis, un seul pour celles qui se
	 * suivent.
	 */
	public static function ponctuation_finale( $paragraphes ) {
		$paragraphes = array_values( $paragraphes );
		$avis        = array();
		$n           = count( $paragraphes );
		$suite       = array();
		foreach ( $paragraphes as $i => $p ) {
			$court = ! self::finit_bien( $p ) && count( preg_split( '/\s+/u', trim( $p ) ) ) < self::PARAGRAPHE_COURT;
			if ( $court ) {
				$suite[] = $i;
				continue;
			}
			if ( $suite ) {
				$avis[] = self::lignes_courtes( $paragraphes, $suite );
				$suite  = array();
			}
			if ( self::finit_bien( $p ) ) {
				continue;
			}
			$fin = self::extrait( $p, -40 );
			if ( $i + 1 < $n && self::reprend_en_bas_de_casse( $paragraphes[ $i + 1 ] ) ) {
				$avis[] = sprintf( 'Le paragraphe %1$d s’arrête au milieu d’une phrase que le suivant reprend (« …%2$s » puis « %3$s… ») : un retour à la ligne de trop, sans doute.',
					$i + 1, self::extrait( $p, -30 ), self::extrait( $paragraphes[ $i + 1 ], 30 ) );
			} else {
				$avis[] = sprintf( 'Le paragraphe %1$d ne se termine par aucune ponctuation (« …%2$s ») : texte tronqué ?', $i + 1, $fin );
			}
		}
		if ( $suite ) {
			$avis[] = self::lignes_courtes( $paragraphes, $suite );
		}
		return $avis;
	}

	/**
	 * L'avis d'une ligne courte sans ponctuation, ou de plusieurs qui se
	 * suivent : « fdgdfgfdg » tapé seul sur sa ligne n'était signalé nulle
	 * part. Le formulaire porte la même règle (lignesCourtes).
	 *
	 * @param string[] $paragraphes Les paragraphes du texte.
	 * @param int[]    $suite       Les rangs, consécutifs, des lignes courtes.
	 */
	private static function lignes_courtes( $paragraphes, $suite ) {
		$premier = $suite[0];
		$dernier = $suite[ count( $suite ) - 1 ];
		if ( 1 === count( $suite ) ) {
			return sprintf( 'Le paragraphe %1$d (%2$s) ne se termine par aucune ponctuation : si c’est un intertitre, posez-le avec le bouton T1 ; sinon, terminez la phrase.',
				$premier + 1, self::cite_court( $paragraphes[ $premier ] ) );
		}
		return sprintf( 'Les paragraphes %1$d %2$s %3$d (%4$s %5$s %6$s) ne se terminent par aucune ponctuation : des intertitres se posent avec le bouton T1, une liste avec le bouton Liste à puces ; sinon, terminez les phrases.',
			$premier + 1, 2 === count( $suite ) ? 'et' : 'à', $dernier + 1,
			self::cite_court( $paragraphes[ $premier ] ), 2 === count( $suite ) ? 'et' : '…', self::cite_court( $paragraphes[ $dernier ] ) );
	}

	/** Une ligne courte entre guillemets, coupée au-delà de quarante caractères. */
	private static function cite_court( $t ) {
		$long = function_exists( 'mb_strlen' ) ? mb_strlen( $t, 'UTF-8' ) : strlen( $t );
		return '« ' . ( $long > 40 ? self::extrait( $t, 40 ) . '…' : $t ) . ' »';
	}

	/**
	 * Un point qui ferme une abréviation, non la phrase : « (xiie–xiiie s.) »,
	 * « av. J.-C. ». L'intertitre « Phase 1 (xiie–xiiie s.) » recevait l'avis
	 * d'une ponctuation finale qu'il n'a pas. Le formulaire porte la même
	 * liste (ABREVIATION_FINALE).
	 */
	const ABREVIATION_FINALE = '/(*UCP)(?:^|[\s(\[«’\'\-–])(?:s|ss|av|apr|ap|env|ca|cf|etc|éd|dir|coll|vol|fig|pl|J\.-C)\.$/iu';

	/**
	 * Un intertitre qui finit par un point, une virgule, un point-virgule ou
	 * un deux-points. Le point d'interrogation, d'exclamation et les points
	 * de suspension restent permis : un titre peut poser une question.
	 */
	public static function intertitres_ponctues( $html ) {
		$avis = array();
		if ( ! preg_match_all( '#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is', (string) $html, $titres ) ) {
			return $avis;
		}
		foreach ( $titres[2] as $titre ) {
			$titre = trim( html_entity_decode( wp_strip_all_tags( $titre ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$nu    = preg_replace( '/[' . preg_quote( self::FERMANTS, '/' ) . ']+$/u', '', $titre );
			$fin   = preg_match( '/.$/us', (string) $nu, $m ) ? $m[0] : '';
			if ( '' === $fin || false === strpos( '.,;:', $fin ) || '..' === substr( $nu, -2 )
				|| ( '.' === $fin && preg_match( self::ABREVIATION_FINALE, (string) $nu ) ) ) {
				continue;
			}
			$long   = function_exists( 'mb_strlen' ) ? mb_strlen( $titre, 'UTF-8' ) : strlen( $titre );
			$avis[] = sprintf( 'L’intertitre « %1$s » finit par « %2$s » : un intertitre ne prend pas de ponctuation finale.',
				$long > 40 ? '…' . self::extrait( $titre, -40 ) : $titre, $fin );
		}
		return $avis;
	}

	/**
	 * Les appels de figure du texte, confrontés aux figures jointes : « fig. 3 »
	 * quand deux figures seulement sont jointes, une figure que le texte
	 * n'appelle jamais, ou un texte qui n'en appelle aucune.
	 */
	public static function appels_de_figure( $texte, $combien ) {
		$appeles = array();
		$ordre   = array();
		if ( preg_match_all( '/(*UCP)\b(?:fig(?:ure)?s?\.?|ill(?:ustration)?s?\.?)\s*(\d+[a-z]?(?:\s*(?:[-–—]|à|to|et|and|,|;|\/)\s*\d+[a-z]?){0,12})/iu',
			(string) $texte, $trouves ) ) {
			foreach ( $trouves[1] as $corps ) {
				foreach ( self::developper( $corps ) as $numero ) {
					if ( ! isset( $appeles[ $numero ] ) ) {
						$ordre[] = $numero;   // l'ordre de la première mention
					}
					$appeles[ $numero ] = true;
				}
			}
		}
		$avis = array();
		// Les figures s'appellent dans l'ordre du texte : la 2 avant la 1, c'est
		// presque toujours une figure mal numérotée, ou jointe dans le mauvais ordre.
		$plus_grand = 0;
		foreach ( $ordre as $numero ) {
			if ( $numero < $plus_grand ) {
				$avis[] = sprintf( "La fig.\u{00A0}%1\$d est appelée avant la fig.\u{00A0}%2\$d\u{00A0}: le texte appelle les figures dans l’ordre.",
					$plus_grand, $numero );
			}
			$plus_grand = max( $plus_grand, $numero );
		}
		ksort( $appeles );
		foreach ( array_keys( $appeles ) as $numero ) {
			if ( $numero > $combien ) {
				$avis[] = 0 === $combien
					? sprintf( 'Le texte appelle la fig. %d, mais aucune figure n’est jointe.', $numero )
					: sprintf( 'Le texte appelle la fig. %1$d, mais %2$s seulement %3$s jointe%4$s.', $numero,
						self::en_lettres( $combien ), 1 === $combien ? 'est' : 'sont', 1 === $combien ? '' : 's' );
			}
		}
		if ( ! empty( $appeles ) ) {
			for ( $rang = 1; $rang <= $combien; $rang++ ) {
				if ( ! isset( $appeles[ $rang ] ) ) {
					$avis[] = sprintf( 'La fig. %d n’est appelée nulle part dans le texte.', $rang );
				}
			}
		} elseif ( $combien > 0 ) {
			// Des figures jointes et pas un appel : le cas le plus courant, qui
			// passait sans rien dire.
			$avis[] = 1 === $combien
				? "Le texte n’appelle pas la figure jointe\u{00A0}: appelez-la, par exemple «\u{00A0}(fig.\u{00A0}1)\u{00A0}»."
				: sprintf( "Le texte n’appelle aucune des %s jointes\u{00A0}: appelez chacune, par exemple «\u{00A0}(fig.\u{00A0}1)\u{00A0}».",
					self::en_lettres( $combien ) );
		}
		return $avis;
	}

	/**
	 * Un appel de figure qui n'a pas la forme de la revue, « (fig. 3) » :
	 * « (figure 3) », « (voir Fig. 2) », « fig 3 », « figs. 1-2 ». Entre
	 * parenthèses seulement pour le mot entier : « la figure 3 montre »
	 * est une phrase, non un appel. Le navigateur dit la même chose
	 * (appelsMalEcrits).
	 */
	const CORPS_D_APPEL = '(\d+[a-z]?(?:\s*(?:[-–—]|à|et|,|;|\/)\s*\d+[a-z]?){0,12})';

	public static function appels_mal_ecrits( $paragraphes ) {
		$avis   = array();
		$motifs = array(
			'/(*UCP)\((?:[^()]*?[^\p{L}\d()])?([Ff]igures?|FIGURES?|Fig\.?|FIG\.?)\s*' . self::CORPS_D_APPEL . '/u',
			'/(*UCP)(?:^|(?<=[^\p{L}\d]))([Ff]igs\.?|[Ff]ig)\s*' . self::CORPS_D_APPEL . '/u',
		);
		foreach ( (array) $paragraphes as $p ) {
			foreach ( $motifs as $motif ) {
				if ( ! preg_match_all( $motif, (string) $p, $trouves, PREG_SET_ORDER ) ) {
					continue;
				}
				foreach ( $trouves as $m ) {
					$corps  = (string) preg_replace( '/\s+/u', ' ', $m[2] );
					$avis[] = sprintf( "«\u{202F}%1\$s %2\$s\u{202F}»\u{00A0}: un appel de figure s’écrit «\u{202F}fig.\u{00A0}%2\$s\u{202F}».",
						$m[1], $corps );
				}
			}
		}
		return array_values( array_unique( $avis ) );
	}

	/**
	 * « 2ème », « XIIème », « 1ère », « 2nde » : l'abréviation juste est « 2e »,
	 * « XIIe », « 1re », « 2de ». On le signale sans corriger : ce peut être
	 * une citation.
	 */
	public static function ordinaux_fautifs( $paragraphes ) {
		$avis = array();
		$motif = '/(*UCP)\b(\d+|[IVXLC]{1,6})(èmes?|emes?|ièmes?|iemes?|è)\b|\b(1|I)(ères?|eres?)\b|\b(\d+)(nde|nd)\b/u';
		foreach ( $paragraphes as $p ) {
			if ( ! preg_match_all( $motif, $p, $trouves, PREG_SET_ORDER ) ) {
				continue;
			}
			foreach ( $trouves as $m ) {
				$nombre  = '' !== ( isset( $m[1] ) ? $m[1] : '' ) ? $m[1] : ( ! empty( $m[3] ) ? $m[3] : $m[5] );
				$suite   = ! empty( $m[2] ) ? $m[2] : ( ! empty( $m[4] ) ? $m[4] : $m[6] );
				$pluriel = 's' === substr( $suite, -1 ) ? 's' : '';
				$suite   = 'nd' === $suite ? $suite : rtrim( $suite, 's' );
				if ( in_array( $suite, array( 'ère', 'ere' ), true ) ) {
					$juste = $nombre . 're' . $pluriel;
				} elseif ( in_array( $suite, array( 'nde', 'nd' ), true ) ) {
					$juste = $nombre . 'de';
				} elseif ( in_array( $nombre, array( '1', 'I' ), true ) ) {
					$juste = $nombre . 'er' . $pluriel;
				} else {
					$juste = $nombre . 'e' . $pluriel;
				}
				$avis[] = sprintf( '« %1$s » s’abrège « %2$s ».', $m[0], $juste );
			}
		}
		return $avis;
	}

	/**
	 * Ce qui, après « en 1 250 » ou « après 2 000 », fait d'un nombre une
	 * quantité et non une année : « en 1 250 tessons », « après 2 000 m² ».
	 * Alternance de motif, reprise telle quelle par le navigateur.
	 */
	const UNITES_APRES_UN_NOMBRE = 'm²|m³|m|cm|mm|km|ha|kg|g|litres?|mètres?|hectares?|euros?|francs?|habitants?|individus?|tessons?|fragments?|tombes?|sépultures?|monnaies?|pièces?|objets?|exemplaires?|restes?|ans|hommes?|personnes?';

	/**
	 * « vers 1 250 », « les années 1 960 » : une année tapée avec une espace.
	 * La typographie ne la soude pas en tranche de milliers ; on la montre.
	 */
	public static function dates_espacees( $paragraphes ) {
		$avis = array();
		foreach ( $paragraphes as $p ) {
			if ( preg_match_all( '/(*UCP)(?:\b(?:en|vers|an|années?|dès|depuis|jusqu’en|jusqu\'en|avant|après)\s+([12] \d{3})\b(?!\s*(?:' . self::UNITES_APRES_UN_NOMBRE . ')\b)|([12] \d{3})\s*(?:av\.|apr?\.|ap\.)\s*J\.-C\.)/iu', $p, $trouves, PREG_SET_ORDER ) ) {
				foreach ( $trouves as $m ) {
					$annee  = trim( ! empty( $m[1] ) ? $m[1] : $m[2] );
					$avis[] = sprintf( '« %1$s » : une année s’écrit sans espace, « %2$s ».', $annee, str_replace( ' ', '', $annee ) );
				}
			}
		}
		return $avis;
	}

	/**
	 * Les figures : leur définition réelle contre la norme annoncée, et
	 * leurs crédits. C'est le nombre de pixels qui décide, non la densité
	 * inscrite dans le fichier : 710 pixels à 300 ppp font six centimètres,
	 * quoi que dise l'en-tête.
	 */
	public static function figures( $figures ) {
		$avis = array();
		list( $petit, $grand ) = self::pixels_de_la_norme();
		foreach ( $figures as $item ) {
			$rang = isset( $item['rang'] ) ? (int) $item['rang'] : 0;
			if ( ! empty( $item['pixels'] ) && is_array( $item['pixels'] ) && Notice_Archeomed_Normes::avis_actif( 'definition' ) ) {
				$l = (int) $item['pixels'][0];
				$h = (int) $item['pixels'][1];
				$ppp = (int) Notice_Archeomed_Normes::valeur( 'photo_ppp' );
				if ( min( $l, $h ) < $petit || max( $l, $h ) < $grand ) {
					$avis[] = sprintf( '%1$s : %2$s × %3$s pixels, soit %4$s × %5$s cm à %6$d ppp — sous la norme de %7$d × %8$d cm. Vérifier que la taille d’impression convient.',
						Notice_Archeomed_Normes::numero_de_figure( $rang ), number_format_i18n( $l ), number_format_i18n( $h ),
						number_format_i18n( $l / $ppp * 2.54, 1 ), number_format_i18n( $h / $ppp * 2.54, 1 ),
						$ppp, (int) Notice_Archeomed_Normes::valeur( 'photo_largeur_cm' ), (int) Notice_Archeomed_Normes::valeur( 'photo_hauteur_cm' ) );
				}
			}
			$titre   = isset( $item['titre'] ) ? trim( $item['titre'] ) : '';
			$legende = isset( $item['legende'] ) ? trim( $item['legende'] ) : '';
			$credits = isset( $item['credits'] ) ? trim( $item['credits'] ) : '';
			if ( '' === $credits && '' !== $titre . $legende && Notice_Archeomed_Normes::avis_actif( 'credits' ) ) {
				$avis[] = sprintf( '%s : pas de crédits (auteur, détenteur des droits).', Notice_Archeomed_Normes::numero_de_figure( $rang ) );
			}
			// Le titre, la légende et les crédits sont du texte brut : l'auteur
			// qui veut un italique l'écrit « *ainsi* » ou « _ainsi_ », et ces
			// signes passaient tels quels dans le Word. On ne les convertit pas
			// — un renvoi « * », un nom de fichier s'y tromperaient —, on le dit.
			foreach ( array( $titre, $legende, $credits ) as $champ ) {
				if ( preg_match( '/(*UCP)(?<![\w*_])([*_])(?=[^\s*_])([^*_\n]{1,80}?)(?<=[^\s*_])\1(?![\w*_])/u', $champ, $m ) ) {
					$avis[] = sprintf( '%1$s : « %2$s » — les astérisques et les soulignés ne font pas d’italique. Mettez « %3$s » en italique dans le Word, puis ôtez-les.',
						Notice_Archeomed_Normes::numero_de_figure( $rang ), $m[0], $m[2] );
					break;
				}
			}
			// Une légende tapée en capitales paraît ainsi sous la figure. Un nom
			// de fichier (« DSC_0042.JPG ») a déjà son avis : il n'en reçoit pas
			// un second.
			$en_capitales = array(
				'la légende'                => array( $titre, 'la' ),
				'le complément de légende'  => array( $legende, 'le' ),
				'le texte alternatif'       => array( isset( $item['alt'] ) && is_scalar( $item['alt'] ) ? self::une_ligne( $item['alt'] ) : '', 'le' ),
			);
			foreach ( $en_capitales as $quoi => $champ ) {
				if ( self::en_capitales( $champ[0] ) && ! self::nom_de_fichier( $champ[0] ) ) {
					$avis[] = sprintf( '%1$s : %2$s est en capitales (« %3$s »). Écrivez-%4$s en minuscules, avec les capitales d’usage.',
						Notice_Archeomed_Normes::numero_de_figure( $rang ), $quoi, $champ[0], $champ[1] );
				}
			}
			// L'accessibilité de la figure : des avis, que la case « accessibilité
			// des figures » des normes permet de taire.
			if ( Notice_Archeomed_Normes::avis_actif( 'accessibilite' ) ) {
				foreach ( self::accessibilite_de_la_figure( $item ) as $phrase ) {
					$avis[] = Notice_Archeomed_Normes::numero_de_figure( $rang ) . "\u{00A0}: " . $phrase;
				}
			}
		}
		return $avis;
	}

	/** La nature d'une figure telle qu'on la garde : une clef connue, ou rien. */
	public static function type_de_figure( $brut ) {
		$brut = is_scalar( $brut ) ? strtolower( trim( (string) $brut ) ) : '';
		return isset( self::TYPES_DE_FIGURE[ $brut ] ) ? $brut : '';
	}

	/**
	 * Ce qu'on dit à l'auteur pour décrire chaque nature de figure : le
	 * formulaire l'affiche sous le choix, avec un exemple.
	 */
	public static function aides_par_type() {
		$nb = "\u{00A0}";
		return array(
			'photo'     => "Dites d’abord le sujet, puis le point de vue et les détails utiles, au présent. «{$nb}Photographie.{$nb}» s’ajoute d’office en tête, sauf si vous commencez par «{$nb}Vue{$nb}» ou «{$nb}Cliché{$nb}». Par exemple{$nb}: «{$nb}Un mur en moellons, vu depuis le nord, porte un chaînage d’angle en pierre de taille.{$nb}»",
			'plan'      => "Commencez par dire ce que c’est{$nb}: «{$nb}Plan.{$nb}», «{$nb}Coupe.{$nb}», «{$nb}Relevé.{$nb}», «{$nb}Dessin.{$nb}» — le formulaire ne peut pas le deviner. Puis ce que la figure représente et comment elle s’organise{$nb}: bâtiments, états, repères. Par exemple{$nb}: «{$nb}Plan. Deux bâtiments occupent l’ouest d’un enclos fossoyé, entourés d’une trentaine de fosses et de silos.{$nb}» Poursuivez à la ligne pour le détail.",
			'carte'     => "Dites la zone figurée, puis ce que désignent les symboles, l’orientation ou l’échelle utiles. «{$nb}Carte.{$nb}» s’ajoute d’office en tête. Poursuivez à la ligne pour le détail.",
			'graphique' => "Dites la sorte de graphique et ce qu’il montre en conclusion. «{$nb}Graphique.{$nb}» s’ajoute d’office en tête, sauf si vous commencez par «{$nb}Diagramme{$nb}», «{$nb}Histogramme{$nb}» ou «{$nb}Courbe{$nb}». Les données elles-mêmes — valeurs, axes, séries — vont à la ligne, sous forme de texte{$nb}: elles sont lues à la suite et publiées sous la légende.",
			'planche'   => "Dites ce que réunit la planche et comment elle est organisée. «{$nb}Planche.{$nb}» s’ajoute d’office en tête. Par exemple{$nb}: «{$nb}Dix tessons de céramique, numérotés de 1 à 10, sur trois rangs.{$nb}» Détaillez chaque élément à la ligne.",
			'tableau'   => "Un tableau en image ne se lit pas à l’écoute{$nb}: résumez ici ce qu’il montre, puis recopiez son contenu à la ligne, ligne par ligne. «{$nb}Tableau.{$nb}» s’ajoute d’office en tête.",
			'autre'     => "Dites d’abord ce qu’est la figure (schéma, fac-similé, restitution…), puis ce qu’elle montre et ce qu’elle apporte au texte.",
		);
	}

	/** Le seuil de l'avis de longueur du texte alternatif, selon les normes. */
	public static function alt_conseille() {
		return max( 1, min( self::ALT_MAX, (int) Notice_Archeomed_Normes::valeur( 'alt_conseille' ) ) );
	}

	/**
	 * Les phrases des avis d'accessibilité, à compléter : le formulaire les
	 * reçoit telles quelles, pour dire au navigateur exactement ce que le
	 * serveur dira à la rédaction. Chacune suit « Fig. N : ».
	 */
	public static function phrases_d_accessibilite() {
		return array(
			'longueur'    => "la description de l’image fait {n}\u{00A0}caractères, pour {max} au plus conseillés dans sa première phrase\u{00A0}; le détail se met à la ligne, à la suite.",
			'fichier'     => "la description de l’image «\u{00A0}{texte}\u{00A0}» est un nom de fichier\u{00A0}; dites plutôt ce qu’on voit.",
			'sans_contenu' => "la description de l’image «\u{00A0}{texte}\u{00A0}» ne dit pas ce qu’on voit\u{00A0}; décrivez-la en une ou deux phrases.",
			'titre'       => 'la description de l’image reprend sa légende, au lieu de dire ce qu’on voit.',
			'legende'     => "la description de l’image reprend le complément de légende\u{00A0}; elle ne le répète pas, elle dit ce qu’on voit.",
			'debut'       => "la description de l’image commence par «\u{00A0}{debut}\u{00A0}», que le lecteur d’écran annonce déjà.",
			'couleur'     => "«\u{00A0}{couleur}\u{00A0}» — l’information ne doit pas reposer sur la seule couleur\u{00A0}; nommez aussi ce qu’elle désigne.",
			'donnees'     => "figure de type {mot}\u{00A0}: son contenu ne se lit pas à l’écoute. Recopiez les données (valeurs, séries, lignes du tableau) dans la description de l’image, à la ligne après sa première phrase.",
			'abreviation' => "«\u{00A0}{forme}\u{00A0}», dans la description de l’image\u{00A0}: la synthèse vocale lit mal les abréviations et les chiffres romains\u{00A0}; écrivez «\u{00A0}{plein}\u{00A0}».",
			// Celle-ci ne suit pas « Fig. N : » : elle porte sur le texte.
			'sigle'       => "Le sigle «\u{00A0}{sigle}\u{00A0}» n’est pas développé à sa première mention\u{00A0}: écrivez par exemple «\u{00A0}{developpement} ({sigle})\u{00A0}».",
			'sigle_casse' => "«\u{00A0}{ecrit}\u{00A0}» s’écrit «\u{00A0}{sigle}\u{00A0}»\u{00A0}: un sigle qu’on épelle prend toutes ses capitales, un sigle qu’on prononce comme un mot n’en prend qu’une, à l’initiale.",
		);
	}

	/** Une phrase d'avis, ses blancs remplis. */
	public static function phrase( $cle, $valeurs = array() ) {
		$phrases = self::phrases_d_accessibilite();
		$remplir = array();
		foreach ( (array) $valeurs as $nom => $valeur ) {
			$remplir[ '{' . $nom . '}' ] = (string) $valeur;
		}
		return isset( $phrases[ $cle ] ) ? strtr( $phrases[ $cle ], $remplir ) : '';
	}

	/**
	 * Les motifs des avis d'accessibilité, écrits pour PHP comme pour le
	 * navigateur : ni assertion arrière, ni propriété Unicode. Tous, sauf
	 * l'extension, se jouent sur le texte plié (voir plier_pour_comparer()),
	 * qui n'a plus que des lettres sans accent, des chiffres et des espaces.
	 */
	public static function motifs_d_accessibilite() {
		return array(
			'sansContenu' => '^(?:' . implode( '|', self::MOTS_SANS_CONTENU ) . ')s?(?: no?)?(?: ?[0-9]+[a-z]?)?$',
			// Les noms que donnent les appareils et les scanners : DSC_0042,
			// IMG_20240512_101010, P1030456.
			'appareil'    => '^(?:dsc|dscn|dscf|img|pict|pxl|scan|p) ?[0-9]{3,}(?: [0-9a-z]+)*$',
			'extension'   => '\.(?:' . implode( '|', self::EXTENSIONS_D_IMAGE ) . ')\s*$',
			'numero'      => '\b(?:figures?|figs?|ills?|illustrations?) ?[0-9]+[a-z]?\b',
		);
	}

	/**
	 * Ce que le formulaire doit savoir pour donner les avis d'accessibilité
	 * comme le serveur : les phrases, les motifs, les listes, les seuils.
	 */
	public static function regles_d_accessibilite() {
		return array(
			'actif'      => Notice_Archeomed_Normes::avis_actif( 'accessibilite' ),
			'conseille'  => self::alt_conseille(),
			'max'        => self::ALT_MAX,
			'phrases'    => self::phrases_d_accessibilite(),
			'motifs'     => self::motifs_d_accessibilite(),
			'types'      => self::TYPES_DE_FIGURE,
			'typesMots'  => self::TYPES_MOTS,
			'avecDonnees' => self::TYPES_AVEC_DONNEES,
			'aidesTypes' => self::aides_par_type(),
			'repriseMin' => self::REPRISE_MOTS_MIN,
			'repriseDice' => self::REPRISE_DICE,
			'sigles'     => Notice_Archeomed_Normes::avis_actif( 'sigles' ) ? self::sigles_de_la_norme() : array(),
			'motsVides'  => self::MOTS_VIDES_DES_SIGLES,
			'lettres'    => self::LETTRES,
			'abreviations'    => self::regles_d_abreviation(),
			'abreviationsMax' => self::ABREVIATIONS_MAX,
			'ordinaux'   => self::ORDINAUX,
			'cardinaux'  => self::CARDINAUX,
			'unites'     => self::UNITES,
		);
	}

	/**
	 * Les motifs des abréviations que la synthèse vocale lit mal, écrits pour
	 * PHP comme pour le navigateur — ni assertion arrière, ni propriété
	 * Unicode, l'insécable écrite telle quelle — et joués sur le texte brut :
	 * le texte plié des autres avis a perdu ses points. Chaque motif prend en
	 * premier groupe ce qui précède la forme (rien, ou ce qui n'est pas une
	 * lettre : « config. » n'est pas visé), en second la forme elle-même.
	 *
	 * « romain » : un siècle en chiffres romains, que suit « e », « er »,
	 * « ème »… ou « s. », « siècle » — « phase II », « bâtiment IV » ne sont
	 * pas des siècles. Les capitales comptent : « vie » n'est pas « VIe ».
	 * « arabe » : « s. » après un nombre, « 12e s. ». « unite » : une unité
	 * abrégée après un nombre ; « m » seul n'est pas visé. « mot » : les
	 * abréviations à point (ABREVIATIONS_A_POINT). Un chiffre arabe seul ne
	 * l'est jamais.
	 */
	public static function regles_d_abreviation() {
		$b       = "[ \t\u{00A0}\u{202F}]";
		$avant   = '(^|[^' . self::LETTRES . '])';
		$apres   = '(?=$|[^' . self::LETTRES . '²³])';
		$suffixe = '(er|re|ère|ème|eme|è|e)';
		$regles  = array(
			array( 'genre' => 'romain', 'drapeaux' => '',
				'motif' => $avant . '(([IVX]+)' . $suffixe . '?(?:' . $b . '+(ss?\.|siècles?' . $apres . '))?)' . $apres ),
			array( 'genre' => 'arabe', 'drapeaux' => '',
				'motif' => $avant . '(([0-9]+)' . $b . '*' . $suffixe . '?' . $b . '*(ss?\.))' ),
			array( 'genre' => 'unite', 'drapeaux' => '',
				// « 1 000 m » est un seul nombre, non « 000 m ».
				'motif' => $avant . '(([0-9]{1,3}(?:' . $b . '[0-9]{3})+(?:[.,][0-9]+)?|[0-9]+(?:[.,][0-9]+)?)' . $b . '*(' . implode( '|', array_keys( self::UNITES ) ) . '))' . $apres ),
		);
		foreach ( self::ABREVIATIONS_A_POINT as $abreviation ) {
			$regles[] = array( 'genre' => 'mot', 'drapeaux' => 'i', 'plein' => $abreviation[1],
				'motif' => $avant . '(' . str_replace( '{b}', $b, $abreviation[0] ) . ')' );
		}
		return $regles;
	}

	/**
	 * Les abréviations d'un texte, dans l'ordre où il les donne : chacune une
	 * fois, trois au plus (ABREVIATIONS_MAX), avec le mot plein qu'on
	 * propose. Deux formes qui commencent au même endroit — « ap. J.-C. » et
	 * « ap. » — ne comptent que pour la plus longue.
	 *
	 * Rend une liste de array( 'forme' => …, 'plein' => … ).
	 */
	public static function abreviations( $texte ) {
		$texte   = (string) $texte;
		$trouves = array();
		foreach ( self::regles_d_abreviation() as $regle ) {
			if ( ! preg_match_all( '/' . $regle['motif'] . '/u' . $regle['drapeaux'], $texte, $prises, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			foreach ( $prises as $prise ) {
				$groupes = array();
				foreach ( $prise as $n => $groupe ) {
					$groupes[ $n ] = -1 === $groupe[1] ? '' : (string) $groupe[0];
				}
				$plein = self::mot_plein( $regle, $groupes );
				if ( '' !== $plein ) {
					$trouves[] = array( 'debut' => (int) $prise[2][1], 'fin' => (int) $prise[2][1] + strlen( $prise[2][0] ),
						'forme' => self::une_ligne( $prise[2][0] ), 'plein' => $plein );
				}
			}
		}
		usort( $trouves, function ( $x, $y ) {
			return $x['debut'] === $y['debut'] ? $y['fin'] - $x['fin'] : $x['debut'] - $y['debut'];
		} );
		$avis  = array();
		$fin   = -1;
		$vues  = array();
		foreach ( $trouves as $trouve ) {
			if ( $trouve['debut'] < $fin ) {
				continue;
			}
			$fin = $trouve['fin'];
			if ( isset( $vues[ $trouve['forme'] ] ) || count( $avis ) >= self::ABREVIATIONS_MAX ) {
				continue;
			}
			$vues[ $trouve['forme'] ] = true;
			$avis[] = array( 'forme' => $trouve['forme'], 'plein' => $trouve['plein'] );
		}
		return $avis;
	}

	/**
	 * Le mot plein d'une abréviation trouvée, d'après les groupes de son
	 * motif ; vide quand ce n'en est pas une : un chiffre romain sans
	 * « e » ni « siècle », un siècle au-delà du vingt et unième.
	 */
	private static function mot_plein( $regle, $groupes ) {
		$g = function ( $n ) use ( $groupes ) {
			return isset( $groupes[ $n ] ) ? $groupes[ $n ] : '';
		};
		$siecles = function ( $mot ) {
			return in_array( $mot, array( 'ss.', 'siècles' ), true ) ? 'siècles' : 'siècle';
		};
		switch ( $regle['genre'] ) {
			case 'mot':
				return (string) $regle['plein'];
			case 'romain':
				$n = self::romain( $g( 3 ) );
				if ( ! isset( self::ORDINAUX[ $n ] ) || ( '' === $g( 4 ) && '' === $g( 5 ) ) ) {
					return '';
				}
				$ordinal = 1 === $n && in_array( $g( 4 ), array( 're', 'ère' ), true ) ? 'première' : self::ORDINAUX[ $n ];
				return $ordinal . ( '' === $g( 5 ) ? '' : ' ' . $siecles( $g( 5 ) ) );
			case 'arabe':
				$n = (int) $g( 3 );
				return ( isset( self::ORDINAUX[ $n ] ) ? self::ORDINAUX[ $n ] : $n . ( 1 === $n ? 'er' : 'e' ) ) . ' ' . $siecles( $g( 5 ) );
			case 'unite':
				if ( ! isset( self::UNITES[ $g( 4 ) ] ) ) {
					return '';
				}
				$valeur = (float) str_replace( ',', '.', (string) preg_replace( '/[^0-9,.]/', '', $g( 3 ) ) );
				$nombre = preg_match( '/^[0-9]+$/', $g( 3 ) ) && isset( self::CARDINAUX[ (int) $g( 3 ) ] ) ? self::CARDINAUX[ (int) $g( 3 ) ] : $g( 3 );
				return $nombre . ' ' . self::UNITES[ $g( 4 ) ][ $valeur >= 2 ? 1 : 0 ];
		}
		return '';
	}

	/** La valeur d'un chiffre romain d'un siècle : I, V et X ; 0 s'il n'y en a pas. */
	private static function romain( $chiffres ) {
		$valeurs = array( 'I' => 1, 'V' => 5, 'X' => 10 );
		$chiffres = (string) $chiffres;
		$n = 0;
		for ( $i = 0, $l = strlen( $chiffres ); $i < $l; $i++ ) {
			if ( ! isset( $valeurs[ $chiffres[ $i ] ] ) ) {
				return 0;
			}
			$ici   = $valeurs[ $chiffres[ $i ] ];
			$suite = $i + 1 < $l && isset( $valeurs[ $chiffres[ $i + 1 ] ] ) ? $valeurs[ $chiffres[ $i + 1 ] ] : 0;
			$n    += $ici < $suite ? -$ici : $ici;
		}
		return $n;
	}

	/**
	 * Les sigles de la norme, lus ligne à ligne : « SIGLE = développement ».
	 * Une ligne vide, une note (« # … ») ou une ligne mal formée sont
	 * ignorées. Un développement qui finit par une parenthèse — « détection
	 * et télémétrie par la lumière (light detection and ranging) » — vaut
	 * sous ses deux formes ; l'avis propose la première.
	 */
	public static function sigles_de_la_norme( $texte = null ) {
		$texte  = null === $texte ? (string) Notice_Archeomed_Normes::valeur( 'sigles' ) : (string) $texte;
		$sigles = array();
		foreach ( preg_split( '/\R/u', $texte ) as $ligne ) {
			$ligne = trim( $ligne );
			if ( '' === $ligne || '#' === $ligne[0]
				|| ! preg_match( '/^([' . self::LETTRES . '][' . self::LETTRES . '&\-]{1,14})\s*=\s*(.+)$/u', $ligne, $m ) ) {
				continue;
			}
			$developpement = trim( (string) preg_replace( '/\s+#.*$/u', '', $m[2] ) );
			$principal     = trim( (string) preg_replace( '/\s*\([^()]*\)$/u', '', $developpement ) );
			if ( '' === $principal || isset( $sigles[ $m[1] ] ) ) {
				continue;
			}
			$formes = array( $principal );
			if ( preg_match( '/\(([^()]+)\)$/u', $developpement, $p ) ) {
				$formes[] = trim( $p[1] );
			}
			$sigles[ $m[1] ] = array( 'sigle' => $m[1], 'developpement' => $principal, 'formes' => $formes );
		}
		return array_values( $sigles );
	}

	/**
	 * Les sigles que le texte emploie sans les développer à leur première
	 * mention. Est développé un sigle dont la phrase de la première mention
	 * porte aussi son développement — à la casse, aux accents et aux
	 * articles près —, ou qui s'y trouve entre parenthèses : « service
	 * régional de l'archéologie de Normandie (SRA) ». Les mentions suivantes
	 * ne comptent pas.
	 *
	 * La règle de la revue : un sigle qu'on épelle s'écrit en capitales
	 * (« CNRS »), un sigle qu'on prononce comme un mot en bas de casse avec
	 * une capitale initiale (« Inrap »). Le premier se reconnaît à sa casse
	 * exacte — « us » n'est pas « US » ; le second sous sa forme ou tout en
	 * capitales — « INRAP », non « lidar », devenu nom commun. Les adresses
	 * web ne comptent pas : « inrap » dans un lien n'est pas une mention.
	 */
	public static function sigles_non_developpes( $paragraphes, $sigles ) {
		// Les adresses sont masquées à longueur égale : les positions trouvées
		// valent encore dans le texte.
		$texte = (string) preg_replace_callback( '#(?:https?://|www\.)\S+#iu', function ( $m ) {
			return str_repeat( ' ', strlen( $m[0] ) );
		}, implode( "\n", (array) $paragraphes ) );
		$avis  = array();
		foreach ( (array) $sigles as $s ) {
			if ( ! preg_match( '/(^|[^' . self::LETTRES . '])(' . self::formes_du_sigle( $s['sigle'] ) . ')(?=$|[^' . self::LETTRES . '])/u',
				$texte, $m, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$avant = substr( $texte, 0, $m[2][1] );
			$apres = substr( $texte, $m[2][1] + strlen( $m[2][0] ) );
			$debut = preg_split( '/[.!?…]\s+|\n/u', $avant );
			$debut = (string) end( $debut );
			$fin   = preg_split( '/[.!?…](?:\s|$)|\n/u', $apres, 2 );
			$fin   = (string) $fin[0];
			// Entre parenthèses : la phrase l'a développé à sa façon.
			if ( false !== strrpos( $debut, '(' ) && ( false === strrpos( $debut, ')' ) || strrpos( $debut, '(' ) > strrpos( $debut, ')' ) ) ) {
				continue;
			}
			$phrase = ' ' . self::plier_sans_articles( $debut . ' ' . $fin ) . ' ';
			$trouve = false;
			foreach ( $s['formes'] as $forme ) {
				$forme = self::plier_sans_articles( $forme );
				$trouve = $trouve || ( '' !== $forme && false !== strpos( $phrase, ' ' . $forme . ' ' ) );
			}
			if ( ! $trouve ) {
				$avis[] = self::phrase( 'sigle', array( 'sigle' => $s['sigle'], 'developpement' => $s['developpement'] ) );
			}
		}
		return $avis;
	}

	/** Les formes sous lesquelles un sigle se reconnaît, en motif : la sienne, et ses capitales s'il se prononce. */
	private static function formes_du_sigle( $sigle ) {
		$capitales = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $sigle, 'UTF-8' ) : strtoupper( $sigle );
		return $capitales === $sigle ? preg_quote( $sigle, '/' ) : preg_quote( $sigle, '/' ) . '|' . preg_quote( $capitales, '/' );
	}

	/**
	 * Les sigles de la liste écrits dans une autre casse que la sienne, selon
	 * la règle de la revue : « INRAP » pour « Inrap », qu'on prononce ;
	 * « Cnrs » pour « CNRS », qu'on épelle. Ce second cas ne vaut qu'à
	 * partir de quatre lettres : « Us » ouvre une phrase, « Sig » n'est pas
	 * fautif à coup sûr. Un avis par sigle, à sa première forme fautive.
	 */
	public static function sigles_mal_ecrits( $paragraphes, $sigles ) {
		$texte = (string) preg_replace( '#(?:https?://|www\.)\S+#iu', ' ', implode( "\n", (array) $paragraphes ) );
		$avis  = array();
		foreach ( (array) $sigles as $s ) {
			$sigle     = $s['sigle'];
			$capitales = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $sigle, 'UTF-8' ) : strtoupper( $sigle );
			if ( $capitales !== $sigle ) {
				$fautif = $capitales;
			} elseif ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $sigle, 'UTF-8' ) : strlen( $sigle ) ) >= 4 ) {
				$fautif = function_exists( 'mb_substr' )
					? mb_substr( $sigle, 0, 1, 'UTF-8' ) . mb_strtolower( mb_substr( $sigle, 1, null, 'UTF-8' ), 'UTF-8' )
					: ucfirst( strtolower( $sigle ) );
			} else {
				continue;
			}
			if ( preg_match( '/(^|[^' . self::LETTRES . '])' . preg_quote( $fautif, '/' ) . '(?=$|[^' . self::LETTRES . '])/u', $texte ) ) {
				$avis[] = self::phrase( 'sigle_casse', array( 'ecrit' => $fautif, 'sigle' => $sigle ) );
			}
		}
		return $avis;
	}

	/** Un texte plié, sans les articles que le développement d'un sigle peut prendre ou perdre. */
	private static function plier_sans_articles( $texte ) {
		$mots = array_diff( explode( ' ', self::plier( $texte ) ), self::MOTS_VIDES_DES_SIGLES, array( '' ) );
		return implode( ' ', $mots );
	}

	/**
	 * Les avis d'accessibilité d'une figure, en phrases sans le numéro :
	 * longueur, nom de fichier, texte qui ne dit rien, reprise du titre ou de
	 * la légende, « Image de… », couleur seule, abréviations, description
	 * recommandée.
	 *
	 * Le texte alternatif réduit à un nom de fichier ou à « Photo » ne reçoit
	 * que cet avis-là : lui dire aussi qu'il reprend le titre « Photo »
	 * n'apprendrait rien de plus.
	 */
	public static function accessibilite_de_la_figure( $item ) {
		if ( ! is_array( $item ) ) {
			return array();
		}
		$texte = function ( $cle ) use ( $item ) {
			return isset( $item[ $cle ] ) && is_scalar( $item[ $cle ] ) ? self::une_ligne( $item[ $cle ] ) : '';
		};
		$rang        = isset( $item['rang'] ) ? (int) $item['rang'] : 0;
		$alt         = $texte( 'alt' );
		$titre       = $texte( 'titre' );
		$legende     = $texte( 'legende' );
		$description = $texte( 'description' );
		$motifs      = self::motifs_d_accessibilite();
		$avis        = array();
		$longueur    = function_exists( 'mb_strlen' ) ? mb_strlen( $alt, 'UTF-8' ) : strlen( $alt );
		if ( $longueur > self::alt_conseille() ) {
			$avis[] = self::phrase( 'longueur', array( 'n' => $longueur, 'max' => self::alt_conseille() ) );
		}
		// Le texte où chercher les abréviations : un nom de fichier ou un
		// « Fig. 2 » est à récrire en entier, son « Fig. » n'en dit pas plus.
		$a_lire = $alt;
		if ( '' !== $alt ) {
			$plie = self::plier_pour_comparer( $alt );
			if ( self::nom_de_fichier( $alt, $texte( 'fichier_depose' ) ) ) {
				$avis[] = self::phrase( 'fichier', array( 'texte' => $alt ) );
				$a_lire = '';
			} elseif ( preg_match( '/' . $motifs['sansContenu'] . '/', $plie ) ) {
				$avis[] = self::phrase( 'sans_contenu', array( 'texte' => $alt ) );
				$a_lire = '';
			} else {
				if ( '' !== $titre && self::reprend( $alt, self::titre_sans_numero( $titre, $rang ) ) ) {
					$avis[] = self::phrase( 'titre' );
				}
				if ( '' !== $legende && self::reprend( $alt, $legende ) ) {
					$avis[] = self::phrase( 'legende' );
				}
				if ( preg_match( self::ALT_DEBUTS, $alt ) ) {
					$avis[] = self::phrase( 'debut', array( 'debut' => implode( ' ', array_slice( preg_split( '/\s+/u', $alt ), 0, 2 ) ) ) );
				}
			}
		}
		if ( preg_match( self::COULEUR_SEULE, $alt . "\n" . $legende, $couleur ) ) {
			$avis[] = self::phrase( 'couleur', array( 'couleur' => $couleur[0] ) );
		}
		// Les abréviations et les chiffres romains, que la synthèse vocale lit
		// de travers : dans le texte alternatif comme dans la description
		// détaillée, que le lecteur d'écran lit aussi.
		foreach ( self::abreviations( $a_lire . "\n" . $description ) as $abreviation ) {
			$avis[] = self::phrase( 'abreviation', $abreviation );
		}
		// Seules les figures qu'on ne comprend que par leurs données — un
		// graphique, un tableau en image — demandent ces données en texte, à la
		// suite du texte alternatif. Pour un plan, une carte ou une photographie,
		// le texte alternatif suffit : réclamer une description de plus à qui a
		// déjà rempli le champ n'apprend rien et inquiète.
		$type = self::type_de_figure( isset( $item['type'] ) ? $item['type'] : '' );
		if ( '' === $description && in_array( $type, self::TYPES_AVEC_DONNEES, true ) ) {
			$avis[] = self::phrase( 'donnees', array( 'mot' => self::TYPES_MOTS[ $type ] ) );
		}
		return $avis;
	}

	/**
	 * L'état d'une figure pour la rédaction : « ok », « a_verifier » (avec
	 * les raisons, celles des avis) ou « a_completer » — pas de texte
	 * alternatif, cas des notices d'avant le champ.
	 *
	 * Il se calcule que les avis du dépôt soient donnés ou non : les taire
	 * aux auteurs ne doit pas cacher à la rédaction ce qui reste à revoir.
	 */
	public static function etat_d_accessibilite( $item ) {
		$alt = is_array( $item ) && isset( $item['alt'] ) && is_scalar( $item['alt'] ) ? self::une_ligne( $item['alt'] ) : '';
		if ( '' === $alt ) {
			return array( 'etat' => 'a_completer', 'raisons' => array( 'Pas de texte alternatif.' ) );
		}
		$raisons = array_map( function ( $phrase ) {
			return function_exists( 'mb_strtoupper' )
				? mb_strtoupper( mb_substr( $phrase, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $phrase, 1, null, 'UTF-8' )
				: ucfirst( $phrase );
		}, self::accessibilite_de_la_figure( $item ) );
		return array( 'etat' => empty( $raisons ) ? 'ok' : 'a_verifier', 'raisons' => $raisons );
	}

	/**
	 * Le texte alternatif tel que le dépôt le garde : une ligne, sans
	 * balise, le chevron devant un chiffre préservé. Non coupé : la coupe se
	 * nomme ailleurs.
	 */
	public static function texte_alternatif_propre( $brut ) {
		return self::une_ligne( sanitize_text_field( (string) preg_replace( '/<(?=[\d=])/', '&lt;', (string) $brut ) ) );
	}

	/**
	 * Le champ « Pour un public empêché de voir », en ses deux parts : le
	 * premier paragraphe est le texte alternatif, que le lecteur d'écran lit
	 * à la place de l'image ; la suite, s'il y en a une, est la description
	 * détaillée, publiée sous la légende. Un seul champ pour l'auteur, qui
	 * ne comprenait pas pourquoi on lui en demandait deux.
	 *
	 * Rend array( texte alternatif brut, description brute ).
	 */
	public static function separer_l_ecoute( $brut ) {
		$lignes = array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', (string) $brut ) ), 'strlen' ) );
		return array( isset( $lignes[0] ) ? $lignes[0] : '', implode( "\n", array_slice( $lignes, 1 ) ) );
	}

	/**
	 * La description détaillée telle que le dépôt la garde : des paragraphes
	 * simples, un par ligne, sans balise. Non coupée.
	 */
	public static function description_propre( $brut ) {
		$propre = sanitize_textarea_field( (string) preg_replace( '/<(?=[\d=])/', '&lt;', (string) $brut ) );
		$lignes = array();
		foreach ( preg_split( '/\R+/u', $propre ) as $ligne ) {
			$ligne = self::une_ligne( $ligne );
			if ( '' !== $ligne ) {
				$lignes[] = $ligne;
			}
		}
		return implode( "\n", $lignes );
	}

	/**
	 * Un texte plié pour être comparé : sans accent, sans casse, sans
	 * ponctuation, les blancs ramenés à une espace.
	 */
	public static function plier_pour_comparer( $texte ) {
		return self::plier( $texte );
	}

	/**
	 * Le texte alternatif reprend-il cet autre texte, à la casse, à la
	 * ponctuation, aux espaces et au « Fig. N » près ? Identique, l'un
	 * contenant l'autre, ou presque tous leurs mots en commun : voir
	 * REPRISE_MOTS_MIN et REPRISE_DICE.
	 */
	public static function reprend( $alt, $autre ) {
		$numero = '/' . self::motifs_d_accessibilite()['numero'] . '/';
		$a = trim( (string) preg_replace( '/ +/', ' ', (string) preg_replace( $numero, ' ', self::plier( $alt ) ) ) );
		$b = trim( (string) preg_replace( '/ +/', ' ', (string) preg_replace( $numero, ' ', self::plier( $autre ) ) ) );
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		$mots_a = explode( ' ', $a );
		$mots_b = explode( ' ', $b );
		if ( min( count( $mots_a ), count( $mots_b ) ) < self::REPRISE_MOTS_MIN ) {
			return false;
		}
		if ( false !== strpos( ' ' . $b . ' ', ' ' . $a . ' ' ) || false !== strpos( ' ' . $a . ' ', ' ' . $b . ' ' ) ) {
			return true;
		}
		$uniques_a = array_unique( $mots_a );
		$uniques_b = array_unique( $mots_b );
		$communs   = count( array_intersect( $uniques_a, $uniques_b ) );
		return 2 * $communs / ( count( $uniques_a ) + count( $uniques_b ) ) >= self::REPRISE_DICE;
	}

	/**
	 * Le texte alternatif n'est-il qu'un nom de fichier : une extension
	 * d'image au bout, le nom que donne un appareil, ou celui du fichier
	 * déposé, avec ou sans son extension ?
	 */
	public static function nom_de_fichier( $alt, $fichier = '' ) {
		$motifs = self::motifs_d_accessibilite();
		$plie   = self::plier( $alt );
		if ( preg_match( '/' . $motifs['extension'] . '/i', (string) $alt ) || preg_match( '/' . $motifs['appareil'] . '/', $plie ) ) {
			return true;
		}
		$fichier = trim( (string) $fichier );
		if ( '' === $fichier || '' === $plie ) {
			return false;
		}
		return $plie === self::plier( $fichier )
			|| $plie === self::plier( (string) preg_replace( '/\.[A-Za-z0-9]{1,5}$/', '', $fichier ) );
	}

	/**
	 * Les personnes : une seule par champ, une institution qui n'est pas une
	 * adresse, un nom qui n'est tapé ni en capitales ni sans capitale.
	 */
	public static function personnes( $d ) {
		$avis  = array();
		$roles = array(
			'resp'     => 'du responsable',
			'coresp'   => 'du co-responsable',
			'coauteur' => 'du co-auteur',
		);
		foreach ( $roles as $cle => $qui ) {
			$prenom = isset( $d[ $cle . '_prenom' ] ) ? trim( $d[ $cle . '_prenom' ] ) : '';
			$nom    = isset( $d[ $cle . '_nom' ] ) ? trim( $d[ $cle . '_nom' ] ) : '';
			$inst   = isset( $d[ $cle . '_inst' ] ) ? trim( $d[ $cle . '_inst' ] ) : '';
			if ( '' === $prenom . $nom ) {
				continue;
			}
			// Métopes attend une personne par entrée : « Jean Dupont, Marie
			// Martin » dans un champ en fait une seule.
			if ( preg_match( '/(*UCP)[,;&]|\s(?:et|and)\s/u', $prenom . ' ' . $nom ) ) {
				$avis[] = sprintf( 'Le nom %1$s semble contenir plusieurs personnes (« %2$s ») : une seule par champ.', $qui, trim( $prenom . ' ' . $nom ) );
			}
			// Une consigne plutôt qu'une question : la revue n'imprime jamais un
			// nom en capitales, et l'auteur sait mieux que nous où vont les
			// siennes. Le formulaire met seul la capitale d'un nom simple tapé
			// en minuscules (capitale_du_nom()) ; ce qui reste ici lui a échappé.
			foreach ( array( 'Le prénom' => $prenom, 'Le nom' => $nom ) as $libelle => $valeur ) {
				if ( self::nom_en_capitales( $valeur ) ) {
					$avis[] = sprintf( '%1$s %2$s est en capitales (« %3$s ») : écrivez-le en minuscules, avec la capitale initiale (« %4$s »).', $libelle, $qui, $valeur,
						function_exists( 'mb_convert_case' ) ? mb_convert_case( $valeur, MB_CASE_TITLE, 'UTF-8' ) : ucwords( strtolower( $valeur ) ) );
				} elseif ( self::nom_en_minuscules( $valeur ) ) {
					$capitale = self::capitale_du_nom( $valeur );
					$avis[]   = $capitale !== $valeur
						? sprintf( '%1$s %2$s n’a pas de capitale (« %3$s ») : écrivez-le « %4$s ».', $libelle, $qui, $valeur, $capitale )
						: sprintf( '%1$s %2$s n’a pas de capitale (« %3$s ») : ajoutez celles que demande sa graphie.', $libelle, $qui, $valeur );
				}
			}
			if ( '' !== $inst && false !== strpos( $inst, '@' ) ) {
				$avis[] = sprintf( 'L’institution %1$s contient une adresse électronique (« %2$s »).', $qui, $inst );
			}
			if ( '' === $inst && 'resp' !== $cle ) {
				$avis[] = sprintf( 'Pas d’institution de rattachement pour le nom %1$s (« %2$s »).', $qui, trim( $prenom . ' ' . $nom ) );
			}
		}
		return $avis;
	}

	/**
	 * Le prénom de chaque personne, confronté aux prénoms connus : un accent
	 * qui semble manquer, une faute de frappe, un prénom et un nom qui
	 * semblent échangés (Notice_Archeomed_Prenoms). Le déposant aussi : il
	 * signe les courriels.
	 */
	public static function prenoms( $d ) {
		$avis  = array();
		$roles = array(
			'resp'     => 'du responsable',
			'coresp'   => 'du co-responsable',
			'coauteur' => 'du co-auteur',
			'deposant' => 'du déposant',
		);
		foreach ( $roles as $cle => $qui ) {
			$avis = array_merge( $avis, Notice_Archeomed_Prenoms::avis(
				isset( $d[ $cle . '_prenom' ] ) ? $d[ $cle . '_prenom' ] : '',
				isset( $d[ $cle . '_nom' ] ) ? $d[ $cle . '_nom' ] : '',
				$qui
			) );
		}
		return $avis;
	}

	/**
	 * Un titre sans le point final qu'on y met par habitude — sauf quand le
	 * point appartient à une abréviation : « Le XXe s. », « av. J.-C. ».
	 */
	public static function sans_point_final( $titre ) {
		$titre = rtrim( (string) $titre );
		if ( '.' !== substr( $titre, -1 ) || '...' === substr( $titre, -3 )
			|| preg_match( '/(*UCP)(?:^|\s)(?:\w{1,3}|\w+\.\S*)\.$/u', $titre ) ) {
			return $titre;
		}
		return rtrim( substr( $titre, 0, -1 ) );
	}

	/**
	 * Les crédits sans les parenthèses dont l'auteur les entoure :
	 * « (Inrap) » devient « Inrap », « ((cl. J. Dupont)) » « cl. J. Dupont ».
	 * Seule la paire qui enferme tout le texte s'ôte : « (A) et (B) » et
	 * « Inrap (relevé J. Dupont) » restent tels quels.
	 */
	public static function credits_sans_parentheses( $credits ) {
		$texte = (string) $credits;
		$s     = self::sans_blancs_aux_bouts( $texte );
		$ote   = false;
		while ( strlen( $s ) > 1 && '(' === $s[0] && ')' === substr( $s, -1 ) ) {
			$l     = strlen( $s );
			$n     = 0;
			$ferme = -1;
			for ( $i = 0; $i < $l; $i++ ) {
				if ( '(' === $s[ $i ] ) {
					++$n;
				} elseif ( ')' === $s[ $i ] ) {
					--$n;
					if ( 0 === $n ) {
						$ferme = $i;
						break;
					}
				}
			}
			if ( $ferme !== $l - 1 ) {
				break;
			}
			$s   = self::sans_blancs_aux_bouts( substr( $s, 1, -1 ) );
			$ote = true;
		}
		return $ote ? $s : $texte;
	}

	/** Un texte sans ses blancs de début et de fin, insécables compris. */
	private static function sans_blancs_aux_bouts( $texte ) {
		return (string) preg_replace( '/^[\s\x{00A0}\x{202F}]+|[\s\x{00A0}\x{202F}]+$/u', '', (string) $texte );
	}

	/**
	 * Le titre d'une figure sans le numéro que l'auteur y a retapé :
	 * « Fig. 1 : Plan » donnait « Fig. 1 Fig. 1 : Plan ». On ne retire que le
	 * numéro qui est bien celui de la figure.
	 */
	public static function titre_sans_numero( $titre, $rang ) {
		$titre = (string) $titre;
		if ( preg_match( '/(*UCP)^\s*(?:fig(?:ure)?|ill(?:ustration)?)\.?\s*(\d+)\s*[:.,—–-]?\s*/iu', $titre, $m )
			&& (int) $m[1] === (int) $rang ) {
			return (string) substr( $titre, strlen( $m[0] ) );
		}
		return $titre;
	}

	/**
	 * Le texte alternatif d'une figure : celui que l'auteur a écrit, ou, pour
	 * une notice d'avant le champ, son titre sans le numéro. Vide si la
	 * figure n'a ni l'un ni l'autre.
	 */
	public static function texte_alternatif( $item ) {
		if ( ! is_array( $item ) ) {
			return '';
		}
		$alt = isset( $item['alt'] ) && is_scalar( $item['alt'] ) ? self::une_ligne( $item['alt'] ) : '';
		if ( '' !== $alt ) {
			return $alt;
		}
		$titre = isset( $item['titre'] ) && is_scalar( $item['titre'] ) ? (string) $item['titre'] : '';
		return self::une_ligne( self::titre_sans_numero( $titre, isset( $item['rang'] ) ? (int) $item['rang'] : 0 ) );
	}

	/**
	 * Le texte de remplacement d'une image, tel que le lecteur d'écran le lit
	 * d'une traite : la nature de la figure en tête (nature_en_tete()), le
	 * texte alternatif, puis la description détaillée, ses paragraphes mis
	 * bout à bout. Une seule ligne, sans mise en forme. Le guide d'écriture
	 * des textes alternatifs de la pépinière DeVisu le veut long et non
	 * limité ; Métopes en fait le « figDesc », sans structure.
	 *
	 * Un morceau qui ne finit pas par une ponctuation en reçoit une, sauf le
	 * dernier : la synthèse vocale marque alors la pause entre le texte
	 * alternatif et le détail, entre deux lignes d'un tableau recopié.
	 *
	 * La page de relecture le prend sans la description
	 * ($avec_la_description à faux) : l'image y renvoie déjà, et elle serait
	 * lue deux fois. Vide quand l'auteur n'a pas écrit de texte alternatif —
	 * une notice d'avant le champ — : chacun garde alors ce qu'il posait,
	 * le titre de la figure, sans nature ajoutée.
	 */
	public static function texte_de_remplacement( $item, $avec_la_description = true ) {
		$alt = is_array( $item ) && isset( $item['alt'] ) && is_scalar( $item['alt'] ) ? self::une_ligne( $item['alt'] ) : '';
		if ( '' === $alt ) {
			return '';
		}
		$morceaux = array();
		$tete     = self::nature_en_tete( isset( $item['type'] ) ? $item['type'] : '', $alt );
		if ( '' !== $tete ) {
			$morceaux[] = $tete . '.';
		}
		$morceaux[] = $alt;
		if ( $avec_la_description && isset( $item['description'] ) && is_scalar( $item['description'] ) ) {
			foreach ( preg_split( '/\R+/u', (string) $item['description'] ) as $ligne ) {
				$ligne = self::une_ligne( $ligne );
				if ( '' !== $ligne ) {
					$morceaux[] = $ligne;
				}
			}
		}
		$dernier = count( $morceaux ) - 1;
		foreach ( $morceaux as $i => $morceau ) {
			if ( $i < $dernier && ! self::finit_bien( $morceau ) ) {
				$morceaux[ $i ] = $morceau . '.';
			}
		}
		return implode( ' ', $morceaux );
	}

	/**
	 * Le mot de la nature qui ouvre le texte de remplacement — « Photographie »,
	 * « Carte » — ou rien : pour un plan, une autre figure, une figure sans
	 * nature, ou un texte qui commence déjà par ce mot ou un équivalent
	 * (« Vue depuis le sud », « Diagramme des effectifs »). Voir
	 * NATURES_EN_TETE.
	 */
	public static function nature_en_tete( $type, $alt ) {
		$type = self::type_de_figure( $type );
		if ( ! isset( self::NATURES_EN_TETE[ $type ] ) ) {
			return '';
		}
		$plie = self::plier( $alt );
		foreach ( self::NATURES_EN_TETE[ $type ][1] as $equivalent ) {
			$mots = array_map( function ( $mot ) {
				return preg_quote( $mot, '/' ) . '[sx]?';
			}, explode( ' ', $equivalent ) );
			if ( preg_match( '/^' . implode( ' ', $mots ) . '(?: |$)/', $plie ) ) {
				return '';
			}
		}
		return self::NATURES_EN_TETE[ $type ][0];
	}

	/** Un texte sur une ligne : retours et blancs multiples ramenés à une espace. */
	public static function une_ligne( $texte ) {
		$propre = preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $texte );
		return trim( null === $propre ? (string) $texte : $propre );
	}

	// ── Outils ───────────────────────────────────────────────────────────

	/** Un texte comparé sans casse, accents ni ponctuation. */
	private static function plier( $texte ) {
		$texte = function_exists( 'remove_accents' ) ? remove_accents( (string) $texte ) : (string) $texte;
		return trim( strtolower( (string) preg_replace( '/[^a-zA-Z0-9]+/', ' ', $texte ) ) );
	}

	private static function finit_bien( $texte ) {
		$texte = preg_replace( '/[' . preg_quote( self::FERMANTS, '/' ) . ']+$/u', '', trim( $texte ) );
		$dernier = preg_match( '/.$/us', (string) $texte, $m ) ? $m[0] : '';
		return '' !== $dernier && false !== strpos( self::PONCTUATION_FINALE, $dernier );
	}

	private static function reprend_en_bas_de_casse( $texte ) {
		$debut = preg_replace( '/^[«“‘(\[{\x{2009}\x{A0} ]+/u', '', (string) $texte );
		return (bool) preg_match( '/^\p{Ll}/u', $debut );
	}

	/** « 3-5 » donne 3, 4, 5 ; « 4 et 6 » donne 4 et 6 ; « 2a » donne 2. */
	private static function developper( $corps ) {
		$corps = preg_replace( '/\s+/u', ' ', trim( $corps ) );
		if ( preg_match( '/^(\d+)\s*(?:[-–—]|à|to)\s*(\d+)$/iu', $corps, $m )
			&& (int) $m[1] <= (int) $m[2] && (int) $m[2] - (int) $m[1] <= 100 ) {
			return range( (int) $m[1], (int) $m[2] );
		}
		preg_match_all( '/\d+/', $corps, $n );
		return array_unique( array_map( 'intval', $n[0] ) );
	}

	/**
	 * Un texte tout en capitales : quatre lettres au moins, aucune minuscule,
	 * une capitale au moins — une écriture sans casse ne crie pas.
	 */
	public static function en_capitales( $texte ) {
		$lettres = preg_replace( '/\PL/u', '', (string) $texte );
		$combien = preg_match_all( '/./us', $lettres );
		return $combien >= 4 && ! preg_match( '/\p{Ll}/u', $lettres ) && preg_match( '/\p{Lu}/u', $lettres );
	}

	/**
	 * Un nom ou un prénom en capitales : trois capitales qui se suivent
	 * (« ROY »), sans minuscule. Des initiales (« J.-CH. ») n'en sont pas.
	 */
	public static function nom_en_capitales( $texte ) {
		$texte = (string) $texte;
		return (bool) preg_match( '/\p{Lu}{3}/u', $texte ) && ! preg_match( '/\p{Ll}/u', $texte );
	}

	/**
	 * Un nom ou un prénom sans aucune capitale : « dupont », « de la tour ».
	 * Une écriture sans casse n'a pas de minuscule et n'est pas visée.
	 */
	public static function nom_en_minuscules( $texte ) {
		$texte = (string) $texte;
		return (bool) preg_match( '/\p{Ll}/u', $texte ) && ! preg_match( '/\p{Lu}/u', $texte );
	}

	/**
	 * La capitale d'un nom simple tapé en minuscules — des lettres, des traits
	 * d'union : « jean-pierre » devient « Jean-Pierre ». Comme capitaleDuNom()
	 * au formulaire. Une particule, une apostrophe, une espace : la place des
	 * capitales ne se devine pas (« de La Tour », « d'Arcy »), le nom reste.
	 */
	public static function capitale_du_nom( $texte ) {
		$texte = (string) $texte;
		$net   = self::sans_blancs_aux_bouts( $texte );
		if ( ! preg_match( '/^\p{Ll}+(?:-\p{Ll}+)*$/u', $net ) ) {
			return $texte;
		}
		return (string) preg_replace_callback( '/(^|-)(\p{Ll})/u', function ( $m ) {
			return $m[1] . ( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $m[2], 'UTF-8' ) : strtoupper( $m[2] ) );
		}, $net );
	}

	private static function extrait( $texte, $longueur ) {
		if ( ! function_exists( 'mb_substr' ) ) {
			return $longueur < 0 ? substr( $texte, $longueur ) : substr( $texte, 0, $longueur );
		}
		return $longueur < 0 ? mb_substr( $texte, $longueur, null, 'UTF-8' ) : mb_substr( $texte, 0, $longueur, 'UTF-8' );
	}

	private static function en_lettres( $n ) {
		$mots = array( 1 => 'une figure', 2 => 'deux figures', 3 => 'trois figures' );
		return isset( $mots[ $n ] ) ? $mots[ $n ] : $n . ' figures';
	}
}
