<?php
/**
 * Générateur de fichier DOCX stylé Métopes (chaîne d'édition XML créée par le Pôle document numérique et l'infrastructure Métopes de l'université de Caen Normandie, https://www.metopes.fr) pour les notices Archéomed.
 *
 * Même principe que le générateur RTF : on ne recrée pas la feuille de
 * styles. On lit le modèle livré avec le plugin — « modele-metopes.docx »
 * pour Métopes 3.1, « modele-metopes-3.2.docx » pour la 3.2 —, on en recopie toutes les pièces (styles.xml, fontTable.xml, thème,
 * numérotation…) et l'on remplace uniquement word/document.xml par un corps
 * de document construit paragraphe par paragraphe.
 *
 * Les styles sont désignés par leur nom affiché dans Word (« TEI_Titre
 * 2+notice »), résolu vers l'identifiant interne (« TEITitre2notice ») en
 * lisant styles.xml. Remplacer le modèle suffit donc à suivre une évolution
 * du gabarit Métopes, sans toucher au code.
 *
 * L'API reproduit celle de Notice_Archeomed_RTF : add_paragraph(),
 * add_raw_paragraph(), char_run(), hyperlink(), html_to_paragraphs(),
 * write_to(). Le contenu « brut » manipulé ici est du XML WordprocessingML,
 * là où la classe RTF manipulait des séquences RTF.
 *
 * @package Notice_Archeomed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notice_Archeomed_DOCX {

	/**
	 * Chemin du modèle .docx.
	 *
	 * @var string
	 */
	private $template = '';

	/**
	 * Nom affiché => identifiant de style, pour les styles de paragraphe.
	 *
	 * @var array
	 */
	private $styles = array();

	/**
	 * Nom affiché => identifiant de style, pour les styles de caractère.
	 *
	 * @var array
	 */
	private $char_styles = array();

	/**
	 * Paragraphes du corps, déjà encodés en WordprocessingML.
	 *
	 * @var array
	 */
	private $body = array();

	/**
	 * Liens hypertexte à déclarer dans document.xml.rels.
	 * Chaque entrée : rId => URL.
	 *
	 * @var array
	 */
	private $links = array();

	/**
	 * Identifiant de relation => chemin de l'image liée, relatif au document.
	 *
	 * @var array
	 */
	private $images = array();

	/**
	 * Identifiant de relation => image incorporée { nom, ext, octets }.
	 *
	 * Les octets entrent dans le fichier, sous « word/media ». C'est ce qu'il
	 * faut quand le document voyage seul — en pièce jointe d'un courriel, il
	 * n'a aucun dossier à côté de lui où aller chercher une figure.
	 *
	 * @var array
	 */
	private $medias = array();

	/**
	 * Message d'erreur éventuel.
	 *
	 * @var string
	 */
	private $error = '';

	/** Le titre du fichier, que Word montre dans ses propriétés. */
	private $titre = '';

	/**
	 * La numérotation à puces des listes du texte : son numéro dans la
	 * numérotation du gabarit, et celui de sa définition. Zéro si le gabarit
	 * n'a pas de numérotation où l'écrire.
	 *
	 * @var int
	 */
	private $num_liste      = 0;
	private $abstract_liste = 0;

	/** Vrai dès qu'un paragraphe de liste entre dans le document. */
	private $listes_posees = false;

	public function __construct( $template_path ) {
		$this->template = $template_path;
		$this->load_template();
	}

	/** Le titre à inscrire dans les propriétés du document. */
	public function definir_le_titre( $titre ) {
		$this->titre = (string) $titre;
	}

	public function get_error() {
		return $this->error;
	}

	public function is_ready() {
		return '' === $this->error;
	}

	/**
	 * Le style du bloc que la rédaction ôte avant de passer au XML.
	 *
	 * Il n'est pas dans le gabarit Métopes, et il n'y sera pas : ce gabarit
	 * s'exporte à neuf à chaque évolution de la feuille, et tout ce qu'on y
	 * ajouterait à la main serait à refaire. Il est donc injecté dans la
	 * feuille de styles au moment d'écrire le fichier — le gabarit livré
	 * reste intact, et le document produit porte le style.
	 *
	 * Son intérêt tient à un geste de Word : un clic droit sur le style, dans
	 * le volet des styles, puis « Sélectionner toutes les occurrences ». Tout
	 * le bloc se prend d'un coup, et se supprime d'une touche.
	 */
	// L'unité de Word pour les longueurs : 914 400 unités par pouce.
	const EMU_PAR_POUCE = 914400;
	// La largeur utile d'une page du gabarit, à la louche : A4 moins ses
	// marges. Une figure plus large déborde de la justification.
	const LARGEUR_UTILE_EMU = 5486400;   // 6 pouces, soit 15,24 cm

	const STYLE_A_SUPPRIMER = 'à supprimer';
	const ID_A_SUPPRIMER    = 'naasupprimer';

	/**
	 * La définition XML du style, à glisser avant la fin de la feuille.
	 */
	private function style_a_supprimer_xml() {
		$base = isset( $this->styles['Normal'] )
			? '<w:basedOn w:val="' . self::esc( $this->styles['Normal'] ) . '"/>' : '';
		return '<w:style w:type="paragraph" w:customStyle="1" w:styleId="'
			. self::ID_A_SUPPRIMER . '">'
			. '<w:name w:val="' . self::esc( self::STYLE_A_SUPPRIMER ) . '"/>'
			. $base
			// « qFormat » le fait paraître dans la galerie des styles : c'est
			// par là qu'on le trouve pour tout sélectionner.
			. '<w:qFormat/>'
			// Gris : le bloc se distingue du texte à l'œil, sans emprunter le
			// surlignement, qui appartient à Métopes et veut dire autre chose.
			. '<w:rPr><w:color w:val="808080"/></w:rPr>'
			. '</w:style>';
	}

	/**
	 * Vérifie le modèle et construit l'index des styles.
	 */
	private function load_template() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			$this->error = "L'extension PHP ZipArchive est requise pour produire un fichier DOCX.";
			return;
		}
		if ( ! file_exists( $this->template ) || ! is_readable( $this->template ) ) {
			$this->error = 'Modèle DOCX introuvable : ' . $this->template;
			return;
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $this->template ) ) {
			$this->error = 'Modèle DOCX illisible (archive invalide).';
			return;
		}
		$styles     = $zip->getFromName( 'word/styles.xml' );
		$numerotage = $zip->getFromName( 'word/numbering.xml' );
		$zip->close();
		// Les numéros de la puce suivent ceux du gabarit : ils ne prennent
		// la place d'aucune de ses listes.
		if ( is_string( $numerotage ) && false !== strpos( $numerotage, '</w:numbering>' ) ) {
			$max = function ( $motif ) use ( $numerotage ) {
				preg_match_all( $motif, $numerotage, $m );
				return $m[1] ? max( array_map( 'intval', $m[1] ) ) : 0;
			};
			$this->num_liste      = $max( '#<w:num\b[^>]*\bw:numId="(\d+)"#' ) + 1;
			$this->abstract_liste = $max( '#<w:abstractNum\b[^>]*\bw:abstractNumId="(\d+)"#' ) + 1;
		}
		if ( false === $styles || '' === $styles ) {
			$this->error = 'Le modèle DOCX ne contient pas de feuille de styles.';
			return;
		}
		$this->index_styles( $styles );
		if ( empty( $this->styles ) ) {
			$this->error = 'Aucun style reconnu dans le modèle DOCX.';
			return;
		}
		// Le style d'effacement n'est pas dans le gabarit : on l'y ajoute pour
		// la durée du document, et « write_to » l'écrira dans la feuille.
		$this->styles[ self::STYLE_A_SUPPRIMER ] = self::ID_A_SUPPRIMER;
	}

	/**
	 * Les noms des styles de la feuille, par type : « paragraphe » ou
	 * « caractere ». C'est parmi eux que se choisit la correspondance d'un
	 * bloc ; « à supprimer », que le plugin injecte, compte parmi les styles
	 * de paragraphe.
	 */
	public function noms_des_styles( $type ) {
		$noms = array_keys( 'caractere' === $type ? $this->char_styles : $this->styles );
		sort( $noms, SORT_NATURAL | SORT_FLAG_CASE );
		return $noms;
	}

	/**
	 * Construit la correspondance nom affiché => styleId à partir de styles.xml.
	 */
	private function index_styles( $xml ) {
		if ( ! preg_match_all( '#<w:style\b([^>]*)>(.*?)</w:style>#s', $xml, $matches, PREG_SET_ORDER ) ) {
			return;
		}
		foreach ( $matches as $m ) {
			$attrs = $m[1];
			$inner = $m[2];
			if ( ! preg_match( '#w:styleId="([^"]+)"#', $attrs, $id ) ) {
				continue;
			}
			if ( ! preg_match( '#<w:name\s+w:val="([^"]+)"#', $inner, $name ) ) {
				continue;
			}
			$type = preg_match( '#w:type="([^"]+)"#', $attrs, $t ) ? $t[1] : 'paragraph';
			$label = html_entity_decode( $name[1], ENT_QUOTES | ENT_XML1, 'UTF-8' );
			if ( 'character' === $type ) {
				$this->char_styles[ $label ] = $id[1];
			} elseif ( 'paragraph' === $type ) {
				$this->styles[ $label ] = $id[1];
			}
		}
	}

	/**
	 * Échappe le texte pour insertion dans du XML.
	 *
	 * Un seul caractère interdit en XML 1.0 rend le document entier illisible
	 * — et avec lui le fascicule de la rubrique, qui reprend toutes les
	 * notices. Or une légende collée depuis Word apporte volontiers son saut
	 * de ligne manuel (U+000B), que l'assainissement de WordPress laisse
	 * passer. On le rend en vrai retour à la ligne, et l'on ôte le reste.
	 * « ENT_SUBSTITUTE » garde le texte quand un octet n'est pas de l'UTF-8 :
	 * sans lui, la chaîne entière disparaîtrait sans rien dire.
	 */
	public static function esc( $text ) {
		$text = (string) $text;
		$text = str_replace( array( "\r\n", "\r", "\x0B" ), "\n", $text );
		// Le chevron isolé, WordPress le garde sous la forme « &lt; » : sans
		// ceci, le document imprimait « Tessons &lt; 2 cm ».
		$text = str_replace( '&lt;', '<', $text );
		$text = htmlspecialchars( $text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8' );
		return (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text );
	}

	/** Le texte à imprimer, en typographie française. */
	private static function typographie( $texte ) {
		return class_exists( 'Notice_Archeomed_Normes' )
			? Notice_Archeomed_Normes::typographie( $texte ) : (string) $texte;
	}

	/**
	 * Les siècles en petites capitales, l'ordinal en exposant : « xii » en
	 * petites capitales puis « e » en exposant, comme la revue les compose.
	 *
	 * L'auteur les tape en capitales, « XIIe s. », parfois l'ordinal en
	 * exposant depuis l'éditeur, parfois en bas de casse quand ses petites
	 * capitales se sont perdues au collage. Revenir en petites capitales à
	 * la main, siècle par siècle, trois cents notices par an, est le genre de
	 * travail qu'une règle fait mieux. On reconnaît un siècle, un millénaire,
	 * ou une suite « IIIe-IVe s. », à ce qui le suit : « s. », « siècle »,
	 * « millénaire ». Un chiffre fait seulement de L ou de C n'en est pas un :
	 * « ce siècle », « le siècle ».
	 *
	 * Les fragments reçus portent déjà leur typographie (« typo ») ; ceux
	 * d'un nom de personne ne se touchent pas.
	 */
	private static function siecles( $runs ) {
		$runs  = array_values( $runs );
		// Les trois normes des siècles : le mot, les chiffres, l'ordinal.
		$normes   = class_exists( 'Notice_Archeomed_Normes' );
		$mot      = $normes ? Notice_Archeomed_Normes::valeur( 'siecle_mot' ) : 'abrege';
		$chiffres = $normes ? Notice_Archeomed_Normes::valeur( 'siecle_chiffres' ) : 'petites_capitales';
		$ordinal  = $normes ? Notice_Archeomed_Normes::valeur( 'siecle_ordinal' ) : 'exposant';
		$ecrire   = function ( $chiffre ) use ( $chiffres ) {
			if ( 'petites_capitales' === $chiffres ) {
				return array( 'typo' => strtolower( $chiffre ), 'pc' => true );
			}
			// « Tel quel » garde aussi les petites capitales que l'auteur a
			// posées de lui-même : elles s'ôtaient avec la règle.
			if ( 'capitales' !== $chiffres ) {
				return array( 'typo' => $chiffre );
			}
			return array( 'typo' => strtoupper( $chiffre ), 'pc' => false );
		};
		$suite = function ( $depuis, $texte_apres ) use ( &$runs ) {
			$reste = $texte_apres;
			for ( $k = $depuis; $k < count( $runs ); $k++ ) {
				$reste .= isset( $runs[ $k ]['typo'] ) ? $runs[ $k ]['typo'] : ( isset( $runs[ $k ]['text'] ) ? $runs[ $k ]['text'] : '' );
				if ( strlen( $reste ) > 40 ) {
					break;
				}
			}
			return $reste;
		};
		// « du Xe au XIIe siècle », « entre le XIe et le XIIe siècle », « fin
		// du XIIe-début du XIIIe siècle » : la liaison, le moment et l'article
		// qui les suivent. Sans eux, seul le dernier siècle passait en petites
		// capitales, et le premier restait en capitales.
		$annonce = '/(*UCP)^(?:[\s\x{A0}]*(?:-|–|—|et|à|au|aux|ou)(?:[\s\x{A0}]*(?:début|milieu|fin))?(?:[\s\x{A0}]+(?:le|la|les|du|des))?[\s\x{A0}]*(?:[IVXLC]+|[ivxlc]+)(?:er|re|e))*[\s\x{A0}]+(?:s\.|siècles?\b|millénaires?\b)/u';
		// « sans_siecles » : un texte qui ne prend aucun enrichissement — le
		// texte alternatif d'une figure, qu'un lecteur d'écran lit tel quel.
		$touchable = function ( $run ) {
			return is_array( $run ) && empty( $run['raw'] ) && isset( $run['typo'] )
				&& empty( $run['nom'] ) && empty( $run['brut'] ) && empty( $run['sans_siecles'] )
				&& ! ( ! empty( $run['cs'] ) && 0 === strpos( (string) $run['cs'], 'TEI_archeoCHR_name' ) );
		};

		// « siècle » s'abrège toujours « s. » après un siècle en chiffres :
		// « au XIIe siècle » s'imprime « au XIIe s. ». Le texte qui précède
		// peut être dans d'autres fragments — l'ordinal en exposant l'est
		// presque toujours. Un point qui suivait « siècles » en fin de phrase
		// se confond avec celui de l'abréviation.
		// Ou, pour une revue qui écrit le mot en entier, « s. » redevient
		// « siècle » — « siècles » après une suite « XIIe-XIIIe » —, et garde
		// son point quand il finissait la phrase.
		$avant = '';
		foreach ( $runs as $i => $run ) {
			if ( 'tel' === $mot || ! $touchable( $run ) ) {
				$avant .= is_array( $run ) && isset( $run['text'] ) ? $run['text'] : '';
				continue;
			}
			$texte = $run['typo'];
			if ( 'entier' === $mot && preg_match_all( '/(*UCP)[\s\x{A0}]+s\.(?=(\s*$|[\s\x{A0}]+\p{Lu})?)/u', $texte, $trouves, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
				$rendu  = '';
				$depuis = 0;
				foreach ( $trouves as $t ) {
					$contexte = $avant . substr( $texte, 0, $t[0][1] );
					$rendu   .= substr( $texte, $depuis, $t[0][1] - $depuis );
					if ( preg_match( '/(*UCP)(?<![\pL\d])([IVXLC]+|[ivxlc]+)(?:er|re|e)$/u', $contexte, $m )
						&& ! preg_match( '/^[lcLC]+$/u', $m[1] ) ) {
						$pluriel = preg_match( '/(*UCP)(?:-|–|—|\bet|\bà|\bou)[\s\x{A0}]*(?:[IVXLC]+|[ivxlc]+)(?:er|re|e)$/u', $contexte );
						$fin     = isset( $t[1] ) && '' !== $t[1][0] || ( $t[0][1] + strlen( $t[0][0] ) === strlen( $texte ) );
						$rendu  .= ' siècle' . ( $pluriel ? 's' : '' ) . ( $fin ? '.' : '' );
					} else {
						$rendu .= $t[0][0];
					}
					$depuis = $t[0][1] + strlen( $t[0][0] );
				}
				$texte = $rendu . substr( $texte, $depuis );
				$runs[ $i ]['typo'] = $texte;
			}
			// « s. » déjà abrégé prend aussi son insécable : « xiie s. », tapé
			// en bas de casse, gardait l'espace ordinaire que « XIIe s. »
			// perdait.
			if ( 'abrege' === $mot && preg_match_all( '/(*UCP)[\s\x{A0}]+(?:siècles?(?![\pL\d])\.?|s\.)/u', $texte, $trouves, PREG_OFFSET_CAPTURE ) ) {
				$rendu  = '';
				$depuis = 0;
				foreach ( $trouves[0] as $t ) {
					$contexte = $avant . substr( $texte, 0, $t[1] );
					$rendu   .= substr( $texte, $depuis, $t[1] - $depuis );
					$rendu   .= ( preg_match( '/(*UCP)(?<![\pL\d])([IVXLC]+|[ivxlc]+)(?:er|re|e)$/u', $contexte, $m )
						&& ! preg_match( '/^[lcLC]+$/u', $m[1] ) )
						? "\u{00A0}s." : $t[0];
					$depuis   = $t[1] + strlen( $t[0] );
				}
				$texte = $rendu . substr( $texte, $depuis );
				$runs[ $i ]['typo'] = $texte;
			}
			$avant .= $texte;
		}

		// L'ordinal déjà en exposant, dans son propre fragment : le chiffre
		// est à la fin du fragment d'avant.
		for ( $i = 1; $i < count( $runs ); $i++ ) {
			$exposant = $runs[ $i ];
			if ( ! $touchable( $exposant ) || empty( $exposant['sup'] )
				|| ! in_array( trim( $exposant['typo'] ), array( 'e', 'er', 're' ), true )
				|| ! $touchable( $runs[ $i - 1 ] ) || ! empty( $runs[ $i - 1 ]['sup'] )
				|| ! preg_match( '/(*UCP)(?<!\pL)([IVXLC]+|[ivxlc]+)$/u', $runs[ $i - 1 ]['typo'], $m )
				|| preg_match( '/^[lcLC]+$/u', $m[1] )
				|| ! preg_match( $annonce, $suite( $i + 1, '' ) ) ) {
				continue;
			}
			$avant = $runs[ $i - 1 ];
			$tete  = substr( $avant['typo'], 0, -strlen( $m[1] ) );
			$chiffre  = array_merge( $avant, $ecrire( $m[1] ) );
			if ( 'ligne' === $ordinal ) {
				$runs[ $i ]['sup'] = false;
			}
			$remplace = array( $chiffre );
			if ( '' !== $tete ) {
				$avant['typo'] = $tete;
				array_unshift( $remplace, $avant );
			}
			array_splice( $runs, $i - 1, 1, $remplace );
			$i += count( $remplace ) - 1;
		}

		// Le chiffre à la fin d'un fragment, l'ordinal en tête du suivant,
		// sans exposant : c'est ce que donne le bouton « Pc » posé sur « xv »
		// avant de taper « e siècle ». L'ordinal restait sur la ligne, et
		// seul le siècle tapé d'un trait sortait comme la revue le compose.
		for ( $i = 0; $i + 1 < count( $runs ); $i++ ) {
			$chiffre = $runs[ $i ];
			$suivant = $runs[ $i + 1 ];
			if ( ! $touchable( $chiffre ) || ! empty( $chiffre['sup'] )
				|| ! $touchable( $suivant ) || ! empty( $suivant['sup'] )
				|| ! preg_match( '/(*UCP)(?<![\pL\d])([IVXLC]+|[ivxlc]+)$/u', $chiffre['typo'], $m )
				|| preg_match( '/^[lcLC]+$/u', $m[1] )
				|| ! preg_match( '/(*UCP)^(er|re|e)(?![\pL\d])/u', $suivant['typo'], $o )
				|| ! preg_match( $annonce, $suite( $i + 2, substr( $suivant['typo'], strlen( $o[1] ) ) ) ) ) {
				continue;
			}
			$tete     = substr( $chiffre['typo'], 0, -strlen( $m[1] ) );
			$reste    = substr( $suivant['typo'], strlen( $o[1] ) );
			$remplace = array();
			if ( '' !== $tete ) {
				$remplace[] = array_merge( $chiffre, array( 'typo' => $tete ) );
			}
			$remplace[] = array_merge( $chiffre, $ecrire( $m[1] ) );
			// L'ordinal ne prend jamais les petites capitales du chiffre.
			$remplace[] = array_merge( $suivant, array( 'typo' => $o[1], 'sup' => 'exposant' === $ordinal, 'pc' => false ) );
			if ( '' !== $reste ) {
				$remplace[] = array_merge( $suivant, array( 'typo' => $reste ) );
			}
			array_splice( $runs, $i, 2, $remplace );
			$i += count( $remplace ) - 1;
		}

		// Le chiffre et son ordinal dans le même fragment.
		$motif = '/(*UCP)(?<![\pL\d])([IVXLC]+|[ivxlc]+)(er|re|e)(?![\pL\d])/u';
		$rendus = array();
		foreach ( $runs as $i => $run ) {
			if ( ! $touchable( $run ) || ! empty( $run['sup'] )
				|| ! preg_match_all( $motif, $run['typo'], $trouves, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				$rendus[] = $run;
				continue;
			}
			$texte  = $run['typo'];
			$depuis = 0;
			foreach ( $trouves as $t ) {
				$chiffre = $t[1][0];
				$fin     = $t[0][1] + strlen( $t[0][0] );
				if ( preg_match( '/^[lcLC]+$/u', $chiffre )
					|| ! preg_match( $annonce, $suite( $i + 1, substr( $texte, $fin ) ) ) ) {
					continue;
				}
				if ( $t[0][1] > $depuis ) {
					$rendus[] = array_merge( $run, array( 'typo' => substr( $texte, $depuis, $t[0][1] - $depuis ) ) );
				}
				$rendus[] = array_merge( $run, $ecrire( $chiffre ) );
				// « Pc » posé sur « XIIe » entier mettait aussi l'exposant en
				// petites capitales.
				$rendus[] = array_merge( $run, array( 'typo' => $t[2][0], 'sup' => 'exposant' === $ordinal, 'pc' => false ) );
				$depuis   = $fin;
			}
			if ( $depuis < strlen( $texte ) ) {
				$rendus[] = array_merge( $run, array( 'typo' => substr( $texte, $depuis ) ) );
			}
		}
		return $rendus;
	}

	/**
	 * Les fragments d'un paragraphe, corrigés chacun en voyant ses voisins.
	 *
	 * Un paragraphe se coupe à chaque changement de mise en forme : « le
	 * *castrum* : il » arrive en trois fragments, et le deux-points tombe en
	 * tête du dernier, loin du mot qu'il suit. Corrigé seul, le fragment ne
	 * saurait ni qu'un mot plein le précède, ni si l'on est dans un titre
	 * anglais cité. On lui donne donc le texte d'avant et celui d'après.
	 */
	private static function typographie_des_fragments( $runs ) {
		if ( ! class_exists( 'Notice_Archeomed_Normes' ) ) {
			return $runs;
		}
		$textes = array();
		foreach ( $runs as $i => $run ) {
			$textes[ $i ] = ( is_array( $run ) && empty( $run['raw'] ) && isset( $run['text'] ) )
				? (string) $run['text'] : ( is_string( $run ) ? $run : '' );
			// Un identifiant ne se retouche pas : « 14 118 0012 » n'est pas
			// un nombre en milliers, et une insécable y fausserait la clé.
			if ( is_array( $run ) && ! empty( $run['brut'] ) ) {
				$runs[ $i ]['typo'] = $textes[ $i ];
			}
		}
		$paragraphe = implode( '', $textes );
		$position   = 0;
		foreach ( $runs as $i => $run ) {
			$texte = $textes[ $i ];
			if ( '' === $texte || ( is_array( $run ) && ! empty( $run['brut'] ) ) ) {
				$position += strlen( $texte );
				continue;
			}
			$avant = substr( $paragraphe, 0, $position );
			$apres = substr( $paragraphe, $position + strlen( $texte ) );
			$run   = is_array( $run ) ? $run : array( 'text' => $run );
			$run['typo'] = Notice_Archeomed_Normes::typographie( $texte, $avant, $avant, $apres );
			$runs[ $i ]  = $run;
			$position   += strlen( $texte );
		}
		return $runs;
	}

	/**
	 * Encapsule du texte dans un <w:t>, en préservant les espaces de bord et
	 * en convertissant les sauts de ligne en <w:br/>.
	 */
	private static function text_nodes( $escaped_text ) {
		$parts = explode( "\n", $escaped_text );
		$out   = '';
		foreach ( $parts as $i => $part ) {
			if ( $i > 0 ) {
				$out .= '<w:br/>';
			}
			if ( '' !== $part ) {
				$out .= '<w:t xml:space="preserve">' . $part . '</w:t>';
			}
		}
		return $out;
	}

	/**
	 * Construit un run (<w:r>) à partir d'une description de segment.
	 */
	private function render_run( $run ) {
		if ( is_string( $run ) ) {
			$run = array( 'text' => $run );
		}
		if ( ! empty( $run['raw'] ) ) {
			return $run['raw'];
		}
		// La typographie française se pose ici, sur le texte qui s'imprime, et
		// non dans « esc », qui sert aussi aux noms de styles et aux adresses.
		if ( isset( $run['typo'] ) ) {
			$text = self::esc( $run['typo'] );
		} elseif ( ! empty( $run['nom'] ) || ( ! empty( $run['cs'] ) && 0 === strpos( (string) $run['cs'], 'TEI_archeoCHR_name' ) ) ) {
			// Un nom d'autorité a déjà ses insécables, posées où il faut : la
			// chaîne coupe le nom sur la dernière espace ordinaire. La règle
			// des initiales soudait « J.-M. Poisson », et le prénom entier
			// passait dans le nom de famille.
			$text = isset( $run['text'] ) ? self::esc( $run['text'] ) : '';
		} else {
			$text = isset( $run['text'] ) ? self::esc( self::typographie( $run['text'] ) ) : '';
		}
		if ( '' === $text ) {
			return '';
		}
		$props = '';
		if ( ! empty( $run['cs'] ) && isset( $this->char_styles[ $run['cs'] ] ) ) {
			$props .= '<w:rStyle w:val="' . self::esc( $this->char_styles[ $run['cs'] ] ) . '"/>';
		}
		if ( ! empty( $run['b'] ) ) {
			$props .= '<w:b/>';
		}
		if ( ! empty( $run['i'] ) ) {
			$props .= '<w:i/>';
		}
		// Les petites capitales d'un siècle : la chaîne les rend en
		// « <hi rend="small-caps"> ».
		if ( ! empty( $run['pc'] ) ) {
			$props .= '<w:smallCaps/>';
		}
		if ( ! empty( $run['sup'] ) ) {
			$props .= '<w:vertAlign w:val="superscript"/>';
		}
		if ( ! empty( $run['sub'] ) ) {
			$props .= '<w:vertAlign w:val="subscript"/>';
		}
		$rpr = '' !== $props ? '<w:rPr>' . $props . '</w:rPr>' : '';
		return '<w:r>' . $rpr . self::text_nodes( $text ) . '</w:r>';
	}

	/**
	 * Renvoie le bloc <w:pPr> portant le style de paragraphe demandé.
	 */
	private function paragraph_props( $style_name ) {
		if ( ! isset( $this->styles[ $style_name ] ) ) {
			return '';
		}
		return '<w:pPr><w:pStyle w:val="' . self::esc( $this->styles[ $style_name ] ) . '"/></w:pPr>';
	}

	/**
	 * Ajoute un paragraphe stylé. $runs est une chaîne de XML déjà construite
	 * ou un tableau de segments.
	 */
	public function add_paragraph( $style_name, $runs ) {
		$xml = '<w:p>' . $this->paragraph_props( $style_name );
		if ( is_array( $runs ) ) {
			foreach ( self::siecles( self::typographie_des_fragments( $runs ) ) as $run ) {
				$xml .= $this->render_run( $run );
			}
		} else {
			$xml .= (string) $runs;
		}
		$xml         .= '</w:p>';
		$this->body[] = $xml;
	}

	/**
	 * Des fragments rendus comme dans un paragraphe : typographie, puis
	 * siècles.
	 *
	 * Le lieu-dit du titre et le titre d'une figure se composent morceau par
	 * morceau, à côté d'un lien ou d'un numéro : ils sortaient sans
	 * apostrophe courbe ni siècle en petites capitales, quand la légende
	 * voisine les avait.
	 */
	public function fragments( $runs ) {
		$xml = '';
		foreach ( self::siecles( self::typographie_des_fragments( (array) $runs ) ) as $run ) {
			$xml .= $this->render_run( $run );
		}
		return $xml;
	}

	/**
	 * Ajoute un paragraphe dont le contenu est déjà du WordprocessingML.
	 */
	public function add_raw_paragraph( $style_name, $xml_content ) {
		$this->body[] = '<w:p>' . $this->paragraph_props( $style_name ) . $xml_content . '</w:p>';
	}

	/**
	 * Un élément de liste : le paragraphe sous son style, et la puce de
	 * Word, celle que pose le bouton « Puces ». C'est elle que la
	 * conversion Métopes reconnaît pour une liste ; une puce tapée dans le
	 * texte n'y serait qu'un caractère.
	 */
	public function add_list_item( $style_name, $xml_content ) {
		$style = isset( $this->styles[ $style_name ] )
			? '<w:pStyle w:val="' . self::esc( $this->styles[ $style_name ] ) . '"/>' : '';
		$puce  = '';
		if ( $this->num_liste > 0 ) {
			$puce                = '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="' . (int) $this->num_liste . '"/></w:numPr>';
			$this->listes_posees = true;
		}
		$props        = $style . $puce;
		$this->body[] = '<w:p>' . ( '' !== $props ? '<w:pPr>' . $props . '</w:pPr>' : '' ) . $xml_content . '</w:p>';
	}

	/**
	 * La numérotation du gabarit, avec la puce des listes du texte : sa
	 * définition après les siennes, son numéro après les siens. L'ordre
	 * est celui que Word exige ; une numérotation qu'on ne sait pas lire
	 * reste telle quelle.
	 */
	private function numerotation_avec_la_puce( $contenu ) {
		if ( ! $this->listes_posees || false === strpos( $contenu, '</w:numbering>' ) ) {
			return $contenu;
		}
		$definition = '<w:abstractNum w:abstractNumId="' . (int) $this->abstract_liste . '">'
			. '<w:multiLevelType w:val="singleLevel"/>'
			. '<w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/>'
			. '<w:lvlText w:val="' . "\u{2022}" . '"/><w:lvlJc w:val="left"/>'
			. '<w:pPr><w:ind w:left="720" w:hanging="360"/></w:pPr></w:lvl></w:abstractNum>';
		$numero     = '<w:num w:numId="' . (int) $this->num_liste . '"><w:abstractNumId w:val="' . (int) $this->abstract_liste . '"/></w:num>';
		// Le numéro, après le dernier « w:num » : avant la marque de
		// nettoyage de Word pour Mac s'il y en a une, sinon avant la fin.
		$fin     = preg_match( '#<w:numIdMacAtCleanup\b#', $contenu, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] : strrpos( $contenu, '</w:numbering>' );
		$contenu = substr( $contenu, 0, $fin ) . $numero . substr( $contenu, $fin );
		// La définition, avant le premier « w:num », qui vient d'être assuré.
		preg_match( '#<w:num(?=[\s>])#', $contenu, $m, PREG_OFFSET_CAPTURE );
		return substr( $contenu, 0, $m[0][1] ) . $definition . substr( $contenu, $m[0][1] );
	}

	/**
	 * Un paragraphe encadré de rouge : ce qui doit arrêter l'œil du
	 * préparateur avant l'import, là où une figure manque.
	 *
	 * Le cadre est posé sur le paragraphe, non sur un style : le modèle de
	 * la revue n'en a pas, et un style ajouté pour un avertissement
	 * passerait dans la chaîne. Celui du paragraphe s'en va avec lui.
	 */
	public function add_framed_paragraph( $style_name, $xml_content ) {
		$bord = '';
		foreach ( array( 'top', 'left', 'bottom', 'right' ) as $cote ) {
			$bord .= '<w:' . $cote . ' w:val="single" w:sz="18" w:space="4" w:color="C00000"/>';
		}
		$style = isset( $this->styles[ $style_name ] )
			? '<w:pStyle w:val="' . self::esc( $this->styles[ $style_name ] ) . '"/>' : '';
		$this->body[] = '<w:p><w:pPr>' . $style . '<w:pBdr>' . $bord . '</w:pBdr></w:pPr>'
			. $xml_content . '</w:p>';
	}

	/**
	 * Rend du texte sans mise en forme sous la forme d'un run, seule façon
	 * valide d'insérer du texte dans un paragraphe WordprocessingML.
	 */
	public function plain( $text ) {
		return $this->render_run( array( 'text' => $text ) );
	}

	/**
	 * Construit un run portant un style de caractère Métopes.
	 */
	public function char_run( $style_name, $text, $nom = false ) {
		// « $nom » : un nom de personne, qui garde ses espaces telles qu'on
		// les a posées — la chaîne le coupe sur la dernière espace ordinaire.
		return $this->render_run( array( 'cs' => $style_name, 'text' => $text, 'nom' => $nom ) );
	}

	/**
	 * Une image liée, posée dans le fil du texte.
	 *
	 * Le fichier n'entre pas dans le document : le paquet le porte dans
	 * « icono/br » et le document le désigne par un chemin relatif. C'est
	 * ainsi que la mise en page travaille — l'image se remplace dans son
	 * dossier sans rouvrir le texte — et c'est ce qui évite d'embarquer cent
	 * figures dans un fichier qu'on s'échange par courriel.
	 *
	 * La taille se donne en pixels et en points par pouce ; elle se convertit
	 * en EMU, l'unité de Word — 914 400 par pouce. Au-delà de la largeur utile
	 * de la page, l'image est réduite en gardant ses proportions : une figure
	 * plus large que la justification déborderait sans que rien ne le dise.
	 *
	 * Rend le XML d'un run, à passer à « add_raw_paragraph ».
	 */
	public function image_liee( $cible, $largeur_px, $hauteur_px, $dpi = 96, $titre = '', $descr = '' ) {
		$rid                  = $this->prochain_rid();
		$this->images[ $rid ] = $cible;
		return $this->dessin( $rid, $largeur_px, $hauteur_px, $dpi,
			'' !== $titre ? $titre : basename( $cible ), true, $descr );
	}

	/**
	 * Une image incorporée : ses octets entrent dans le fichier.
	 *
	 * Le lien de « image_liee » ne résout que si l'icono est à côté du
	 * document, ce qui n'est vrai que dans le dossier. Le document envoyé par
	 * courriel, lui, part seul : Word y posait un cadre vide, et l'auteur
	 * croyait ses illustrations perdues. Il porte donc ses figures avec lui —
	 * une basse définition, la même que celle du dossier, qui n'alourdit pas
	 * la pièce jointe au-delà du raisonnable.
	 *
	 * Rend une chaîne vide si le fichier est illisible : une figure manquante
	 * vaut mieux qu'un document que Word refuse d'ouvrir.
	 */
	public function image_incluse( $chemin, $largeur_px, $hauteur_px, $dpi = 96, $titre = '', $descr = '' ) {
		$chemin = (string) $chemin;
		$ext    = strtolower( pathinfo( $chemin, PATHINFO_EXTENSION ) );
		if ( '' === self::type_image( $ext ) || ! is_readable( $chemin ) ) {
			return '';
		}
		$octets = @file_get_contents( $chemin );
		if ( false === $octets || '' === $octets ) {
			return '';
		}
		$rid = $this->prochain_rid();
		// Le préfixe « na- » écarte le risque d'écraser une image du gabarit :
		// « media/image1.jpg » est le nom que Word donne aux siennes.
		$this->medias[ $rid ] = array(
			'nom'    => 'media/na-' . count( $this->medias ) . '.' . $ext,
			'ext'    => $ext,
			'octets' => $octets,
		);
		return $this->dessin( $rid, $largeur_px, $hauteur_px, $dpi,
			'' !== $titre ? $titre : basename( $chemin ), false, $descr );
	}

	/**
	 * Un texte sur une seule ligne : retours et blancs multiples ramenés à
	 * une espace. Le texte de remplacement d'une image ne porte qu'un
	 * paragraphe.
	 */
	public static function une_ligne( $texte ) {
		$propre = preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $texte );
		return trim( null === $propre ? (string) $texte : $propre );
	}

	/**
	 * La feuille de styles, sa langue par défaut déclarée en français.
	 *
	 * Un lecteur d'écran choisit sa voix d'après la langue du document : une
	 * feuille sans langue déclarée faisait lire la notice et ses textes
	 * alternatifs avec la prononciation de la machine. Le gabarit livré la
	 * déclare déjà ; une feuille déposée qui l'omettrait la reçoit ici, et
	 * celle qui en déclare une autre la garde.
	 */
	private static function langue_francaise( $xml ) {
		if ( preg_match( '#<w:rPrDefault>\s*<w:rPr>(.*?)</w:rPr>#s', $xml, $m ) ) {
			if ( preg_match( '#<w:lang\b[^>]*\bw:val="#', $m[1] ) ) {
				return $xml;
			}
			$rpr = preg_match( '#<w:lang\b#', $m[1] )
				? preg_replace( '#<w:lang\b#', '<w:lang w:val="fr-FR"', $m[1], 1 )
				: $m[1] . '<w:lang w:val="fr-FR"/>';
			return str_replace( '<w:rPr>' . $m[1] . '</w:rPr>', '<w:rPr>' . $rpr . '</w:rPr>', $xml );
		}
		$defaut = '<w:rPrDefault><w:rPr><w:lang w:val="fr-FR"/></w:rPr></w:rPrDefault>';
		if ( preg_match( '#<w:rPrDefault\s*/>#', $xml ) ) {
			$propre = preg_replace( '#<w:rPrDefault\s*/>#', $defaut, $xml, 1 );
		} elseif ( preg_match( '#<w:docDefaults\s*>#', $xml ) && false === strpos( $xml, '<w:rPrDefault' ) ) {
			$propre = preg_replace( '#<w:docDefaults\s*>#', '<w:docDefaults>' . $defaut, $xml, 1 );
		} elseif ( false === strpos( $xml, '<w:docDefaults' ) ) {
			$propre = preg_replace( '#(<w:styles\b[^>]*>)#', '$1<w:docDefaults>' . $defaut . '</w:docDefaults>', $xml, 1 );
		} else {
			return $xml;
		}
		return null === $propre ? $xml : $propre;
	}

	/**
	 * Un identifiant de relation qui n'a pas encore servi. Les deux registres
	 * se comptent ensemble : deux relations de même nom, et Word ouvre le
	 * document sur une figure de travers.
	 */
	private function prochain_rid() {
		return 'rIdNAimg' . ( count( $this->images ) + count( $this->medias ) + 1 );
	}

	/**
	 * Le type MIME d'une extension d'image, ou une chaîne vide si l'extension
	 * n'est pas de celles qu'un DOCX sait porter.
	 */
	private static function type_image( $ext ) {
		$types = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'tif'  => 'image/tiff',
			'tiff' => 'image/tiff',
		);
		$ext = strtolower( (string) $ext );
		return isset( $types[ $ext ] ) ? $types[ $ext ] : '';
	}

	/**
	 * Le dessin proprement dit, commun aux deux manières de poser une image.
	 * Seul l'attribut du « blip » les sépare : « r:link » désigne un fichier
	 * voisin, « r:embed » un fichier que le document porte.
	 */
	private function dessin( $rid, $largeur_px, $hauteur_px, $dpi, $nom, $lie, $descr = '' ) {
		$largeur_px = max( 1, (int) $largeur_px );
		$hauteur_px = max( 1, (int) $hauteur_px );
		$dpi        = $dpi > 0 ? (int) $dpi : 96;

		$cx = (int) round( $largeur_px / $dpi * self::EMU_PAR_POUCE );
		$cy = (int) round( $hauteur_px / $dpi * self::EMU_PAR_POUCE );
		if ( $cx > self::LARGEUR_UTILE_EMU ) {
			$cy = (int) round( $cy * self::LARGEUR_UTILE_EMU / $cx );
			$cx = self::LARGEUR_UTILE_EMU;
		}
		$cx = max( 1, $cx );
		$cy = max( 1, $cy );

		$id  = 1000 + count( $this->images ) + count( $this->medias );
		$alt = self::esc( self::une_ligne( '' !== trim( (string) $descr ) ? $descr : $nom ) );

		return '<w:r><w:drawing>'
			. '<wp:inline distT="0" distB="0" distL="0" distR="0">'
			. '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
			. '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
			// « descr » est le texte de remplacement de l'image — « Afficher
			// le texte de remplacement » dans Word, où la documentation
			// Métopes (« Styler les figures ») dit de décrire le visuel. C'est
			// le texte alternatif que l'auteur a écrit, la nature de la figure
			// en tête et la description détaillée à la suite
			// (Notice_Archeomed_Controles::texte_de_remplacement()) ; à défaut,
			// pour une notice d'avant ce champ, le titre de la figure, comme
			// avant.
			// Le même texte va dans « title » : LibreOffice range « descr »
			// sous « Description » et affiche « title » comme texte
			// alternatif — sous Linux, on le croyait absent.
			. '<wp:docPr id="' . $id . '" name="' . self::esc( $nom ) . '" descr="' . $alt
			. '" title="' . $alt . '"/>'
			. '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
			. '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
			. '<pic:pic>'
			. '<pic:nvPicPr><pic:cNvPr id="' . $id . '" name="' . self::esc( $nom ) . '"/>'
			. '<pic:cNvPicPr/></pic:nvPicPr>'
			// « r:link » désigne l'image sans l'inclure ; « r:embed » la prend
			// dans le fichier. Le dossier veut la première, le courriel la
			// seconde.
			. '<pic:blipFill><a:blip ' . ( $lie ? 'r:link' : 'r:embed' ) . '="' . $rid . '"/>'
			. '<a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
			. '<pic:spPr><a:xfrm><a:off x="0" y="0"/>'
			. '<a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
			. '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
			. '</pic:pic></a:graphicData></a:graphic>'
			. '</wp:inline></w:drawing></w:r>';
	}

	/**
	 * Construit un lien hypertexte. La relation est enregistrée pour être
	 * écrite dans document.xml.rels au moment de l'assemblage.
	 */
	public function hyperlink( $url, $label ) {
		$rid                 = 'rIdNA' . ( count( $this->links ) + 1 );
		$this->links[ $rid ] = $url;
		// Le style des liens se règle comme les autres ; « Hyperlink » est
		// celui de Word, et le repli quand rien n'est réglé.
		$nom_du_style        = class_exists( 'Notice_Archeomed_Styles' ) ? Notice_Archeomed_Styles::de( 'lien' ) : 'Hyperlink';
		$style               = isset( $this->char_styles[ $nom_du_style ] )
			? '<w:rStyle w:val="' . self::esc( $this->char_styles[ $nom_du_style ] ) . '"/>'
			: '';
		// Un terme de période — « XIIe siècle » — a son siècle en petites
		// capitales comme le texte : le lien peut donc porter plusieurs runs.
		$morceaux = self::siecles( array( array( 'text' => $label, 'typo' => self::typographie( $label ) ) ) );
		$xml      = '';
		foreach ( $morceaux as $morceau ) {
			$props = $style . ( ! empty( $morceau['pc'] ) ? '<w:smallCaps/>' : '' )
				. ( ! empty( $morceau['sup'] ) ? '<w:vertAlign w:val="superscript"/>' : '' );
			$xml  .= '<w:r><w:rPr>' . $props . '</w:rPr>'
				. self::text_nodes( self::esc( $morceau['typo'] ) ) . '</w:r>';
		}
		return '<w:hyperlink r:id="' . $rid . '">' . $xml . '</w:hyperlink>';
	}

	/**
	 * Convertit le HTML restreint de l'éditeur en une liste de paragraphes,
	 * chacun rendu sous forme de runs WordprocessingML.
	 */
	public function html_to_paragraphs( $html ) {
		return array_column( $this->html_to_blocs( $html ), 'runs' );
	}

	/**
	 * Le texte de l'éditeur en blocs : paragraphes et intertitres. Chaque
	 * bloc porte son niveau — 0 pour un paragraphe, 1 pour un intertitre
	 * « h3 », 2 pour le « h4 » d'une notice ancienne, que le document rend
	 * comme un intertitre — et ses
	 * runs. Le style de chaque niveau est celui que la correspondance des
	 * styles lui donne.
	 */
	public function html_to_blocs( $html ) {
		$html = (string) $html;
		if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
			return array();
		}
		$html   = preg_replace( '#<br\s*/?>#i', "\n", $html );
		// Un intertitre s'ouvre sur une marque de bloc suivie de son niveau.
		$html   = preg_replace( '#<h([34])\b[^>]*>#i', "\x00\x01$1", $html );
		$html   = preg_replace( '#</h[34]\s*>#i', "\x00", $html );
		// Un élément de liste, sur sa marque à lui.
		$html   = preg_replace( '#<li\b[^>]*>#i', "\x00\x02", $html );
		$html   = preg_replace( '#</li\s*>|</?[uo]l\b[^>]*>#i', "\x00", $html );
		$html   = preg_replace( '#</p>#i', "\x00", $html );
		$html   = preg_replace( '#<p[^>]*>#i', '', $html );
		$out    = array();
		foreach ( explode( "\x00", $html ) as $chunk ) {
			$niveau = 0;
			$liste  = false;
			if ( preg_match( '/^\x01([34])/', $chunk, $m ) ) {
				$niveau = (int) $m[1] - 2;
				$chunk  = substr( $chunk, 2 );
			} elseif ( 0 === strpos( $chunk, "\x02" ) ) {
				$liste = true;
				$chunk = substr( $chunk, 1 );
			}
			if ( '' === trim( wp_strip_all_tags( $chunk ) ) ) {
				continue;
			}
			$out[] = array( 'niveau' => $niveau, 'liste' => $liste, 'runs' => $this->inline_html_to_runs( $chunk ) );
		}
		return $out;
	}

	/**
	 * Convertit les balises en ligne d'un fragment HTML en runs. Le formatage
	 * est cumulatif : une pile suit les balises ouvertes, et chaque portion de
	 * texte est émise avec l'ensemble des attributs actifs.
	 */
	private function inline_html_to_runs( $fragment ) {
		$known = array(
			'strong' => 'b',
			'b'      => 'b',
			'em'     => 'i',
			'i'      => 'i',
			'sup'    => 'sup',
			'sub'    => 'sub',
		);
		$parts = preg_split( '#(<[^>]+>)#', $fragment, -1, PREG_SPLIT_DELIM_CAPTURE );
		$stack = array();
		$xml   = '';
		$runs  = array();
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^</\s*([a-zA-Z0-9]+)#', $part, $m ) ) {
					$tag = strtolower( $m[1] );
					if ( 'span' === $tag ) {
						// Le dernier « span » ouvert, petites capitales ou non.
						for ( $k = count( $stack ) - 1; $k >= 0; $k-- ) {
							if ( 'pc' === $stack[ $k ] || 'span' === $stack[ $k ] ) {
								array_splice( $stack, $k, 1 );
								break;
							}
						}
					} elseif ( isset( $known[ $tag ] ) ) {
						$idx = array_search( $known[ $tag ], $stack, true );
						if ( false !== $idx ) {
							array_splice( $stack, $idx, 1 );
						}
					}
				} elseif ( preg_match( '#^<\s*([a-zA-Z0-9]+)#', $part, $m ) ) {
					$tag = strtolower( $m[1] );
					if ( 'span' === $tag && ! preg_match( '#/\s*>$#', $part ) ) {
						// Les petites capitales que l'auteur a posées avec le
						// bouton de l'éditeur ; un autre « span » ne fait rien.
						$stack[] = preg_match( '#\bclass\s*=\s*["\'][^"\']*\bna-pc\b#i', $part ) ? 'pc' : 'span';
					} elseif ( isset( $known[ $tag ] ) && ! preg_match( '#/\s*>$#', $part ) ) {
						$stack[] = $known[ $tag ];
					}
				}
				continue;
			}
			$text = html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( '' === $text ) {
				continue;
			}
			$run = array( 'text' => $text );
			foreach ( $stack as $attr ) {
				$run[ $attr ] = true;
			}
			$runs[] = $run;
		}
		// Les fragments du paragraphe se corrigent ensemble : l'italique
		// d'un mot ne doit pas couper le deux-points qui le suit de ce mot.
		foreach ( self::siecles( self::typographie_des_fragments( $runs ) ) as $run ) {
			$xml .= $this->render_run( $run );
		}
		return $xml;
	}

	/**
	 * Assemble le document et l'écrit sur disque. Toutes les pièces du modèle
	 * sont recopiées ; seuls document.xml et ses relations sont régénérés.
	 */
	public function write_to( $dir, $basename ) {
		if ( ! $this->is_ready() ) {
			return '';
		}
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			$this->error = 'Répertoire temporaire non accessible en écriture.';
			return '';
		}
		$path = trailingslashit( $dir ) . $basename;

		$src = new ZipArchive();
		if ( true !== $src->open( $this->template ) ) {
			$this->error = 'Modèle DOCX illisible au moment de l\'assemblage.';
			return '';
		}
		// On récupère la mise en page (format de page, marges) du modèle.
		$original   = $src->getFromName( 'word/document.xml' );
		$sect       = '';
		if ( is_string( $original ) && preg_match( '#<w:sectPr\b.*?</w:sectPr>#s', $original, $m ) ) {
			$sect = $m[0];
			// Le gabarit est au format Letter américain : on impose l'A4, que
			// porte le stylage de référence et sur lequel se calcule la
			// largeur utile des figures.
			$sect = preg_replace( '#<w:pgSz\b[^>]*/>#', '<w:pgSz w:w="11906" w:h="16838"/>', $sect );
		}
		$rels_src = $src->getFromName( 'word/_rels/document.xml.rels' );

		$dest = new ZipArchive();
		if ( true !== $dest->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			$src->close();
			$this->error = 'Création du fichier DOCX impossible.';
			return '';
		}
		for ( $i = 0; $i < $src->numFiles; $i++ ) {
			$name = $src->getNameIndex( $i );
			if ( 'word/document.xml' === $name || 'word/_rels/document.xml.rels' === $name ) {
				continue; // Régénérés ci-dessous.
			}
			$contenu = $src->getFromIndex( $i );
			// Le gabarit garde le chemin du modèle Word auquel il était
			// attaché quand quelqu'un l'a enregistré : un chemin absolu sur
			// un poste, avec un nom d'utilisateur et un compte d'hébergement.
			// Il était recopié tel quel dans chaque document produit — donc
			// envoyé à chaque auteur — et il ne sert à rien : la machine qu'il
			// désigne n'est celle de personne d'autre. Il s'ôte ici plutôt
			// qu'à la main dans le gabarit, qui se remplace à neuf à chaque
			// évolution de la feuille et le rapporterait.
			if ( 'word/settings.xml' === $name && is_string( $contenu ) ) {
				$contenu = preg_replace( '#<w:attachedTemplate\b[^>]*/>#', '', $contenu );
			}
			if ( 'word/_rels/settings.xml.rels' === $name && is_string( $contenu ) ) {
				$contenu = preg_replace(
					'#<Relationship\b[^>]*attachedTemplate[^>]*/>#', '', $contenu );
			}
			// Les propriétés du gabarit — sa date, ses 453 mots, ses deux
			// pages — passaient telles quelles dans chaque notice.
			if ( 'docProps/core.xml' === $name && is_string( $contenu ) ) {
				$contenu = $this->proprietes_du_document( $contenu );
			}
			if ( 'docProps/app.xml' === $name && is_string( $contenu ) ) {
				$contenu = preg_replace(
					'#<(TotalTime|Pages|Words|Characters|Lines|Paragraphs|CharactersWithSpaces)>[^<]*</\1>#', '', $contenu );
			}
			if ( '[Content_Types].xml' === $name && is_string( $contenu ) ) {
				$contenu = $this->types_de_contenu( $contenu );
			}
			if ( 'word/numbering.xml' === $name && is_string( $contenu ) ) {
				$contenu = $this->numerotation_avec_la_puce( $contenu );
			}
			if ( 'word/styles.xml' === $name && is_string( $contenu ) ) {
				$contenu = self::langue_francaise( $contenu );
				// Le style d'effacement entre ici, juste avant la fermeture.
				// Si la balise manquait, on laisse la feuille telle quelle
				// plutôt que d'écrire un XML bancal.
				$pos = strrpos( $contenu, '</w:styles>' );
				if ( false !== $pos ) {
					$contenu = substr( $contenu, 0, $pos )
						. $this->style_a_supprimer_xml()
						. substr( $contenu, $pos );
				}
			}
			$dest->addFromString( $name, $contenu );
		}
		$src->close();

		foreach ( $this->medias as $media ) {
			$dest->addFromString( 'word/' . $media['nom'], $media['octets'] );
		}
		$dest->addFromString( 'word/document.xml', $this->document_xml( $sect ) );
		$dest->addFromString( 'word/_rels/document.xml.rels', $this->rels_xml( $rels_src ) );
		$dest->close();

		return $path;
	}

	/** Le titre et les dates du document, à la place de ceux du gabarit. */
	private function proprietes_du_document( $xml ) {
		$maintenant = gmdate( 'Y-m-d\TH:i:s\Z' );
		$xml = preg_replace( '#(<dcterms:(created|modified)\b[^>]*>)[^<]*(</dcterms:\2>)#',
			'${1}' . $maintenant . '${3}', $xml );
		if ( '' !== $this->titre ) {
			$titre = self::esc( $this->titre );
			$xml   = preg_replace_callback( '#<dc:title\s*/>|<dc:title>[^<]*</dc:title>#',
				function () use ( $titre ) {
					return '<dc:title>' . $titre . '</dc:title>';
				}, $xml, 1 );
		}
		return $xml;
	}

	/**
	 * Déclare au manifeste les extensions des images incorporées.
	 *
	 * Un DOCX qui porte un fichier dont le type n'est pas déclaré est refusé
	 * par Word — non pas dégradé, refusé. Le gabarit déclare déjà les siennes
	 * s'il a des images ; on n'ajoute que ce qui manque.
	 */
	private function types_de_contenu( $xml ) {
		$ajouts = '';
		$vus    = array();
		foreach ( $this->medias as $media ) {
			$ext = $media['ext'];
			if ( isset( $vus[ $ext ] ) ) {
				continue;
			}
			$vus[ $ext ] = true;
			if ( preg_match( '#<Default\b[^>]*Extension="' . preg_quote( $ext, '#' ) . '"#i', $xml ) ) {
				continue;
			}
			$ajouts .= '<Default Extension="' . self::esc( $ext ) . '"'
				. ' ContentType="' . self::type_image( $ext ) . '"/>';
		}
		if ( '' === $ajouts ) {
			return $xml;
		}
		$pos = strrpos( $xml, '</Types>' );
		if ( false === $pos ) {
			// Manifeste inattendu : on le laisse intact plutôt que d'écrire
			// un XML bancal, quitte à perdre les figures.
			return $xml;
		}
		return substr( $xml, 0, $pos ) . $ajouts . substr( $xml, $pos );
	}

	/**
	 * Corps du document.
	 */
	private function document_xml( $sect_pr ) {
		$ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
			. ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
			// Les trois espaces de noms du dessin. Sans eux, Word refuse
			// d'ouvrir le document au lieu d'ignorer les images : une balise
			// dont le préfixe n'est pas déclaré rend le XML invalide.
			. ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
			. ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
			. ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:document ' . $ns . '><w:body>'
			. implode( '', $this->body )
			. $sect_pr
			. '</w:body></w:document>';
	}

	/**
	 * Relations du document : celles du modèle, moins ses anciens liens
	 * hypertexte, plus ceux que nous venons de créer.
	 */
	private function rels_xml( $original ) {
		$hyperlink_type = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink';
		$kept           = '';
		if ( is_string( $original ) && '' !== $original ) {
			if ( preg_match_all( '#<Relationship\b[^>]*/>#', $original, $m ) ) {
				foreach ( $m[0] as $rel ) {
					// On écarte les liens du modèle : ils ne sont plus référencés.
					if ( false !== strpos( $rel, $hyperlink_type ) ) {
						continue;
					}
					$kept .= $rel;
				}
			}
		}
		$new = '';
		foreach ( $this->links as $rid => $url ) {
			$new .= '<Relationship Id="' . self::esc( $rid ) . '"'
				. ' Type="' . $hyperlink_type . '"'
				. ' Target="' . self::esc( $url ) . '"'
				. ' TargetMode="External"/>';
		}
		// Les images liées : le fichier n'entre pas dans le document, il est
		// désigné à côté de lui. C'est ce que la chaîne attend — l'icono vit
		// dans son dossier, le document l'appelle.
		$image_type = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image';
		foreach ( $this->images as $rid => $cible ) {
			$new .= '<Relationship Id="' . self::esc( $rid ) . '"'
				. ' Type="' . $image_type . '"'
				. ' Target="' . self::esc( $cible ) . '"'
				. ' TargetMode="External"/>';
		}
		// Les images incorporées : le fichier est dans le document, et la
		// cible se lit depuis « word/ ». Pas de « TargetMode », qui ferait
		// chercher au dehors ce qui est au dedans.
		foreach ( $this->medias as $rid => $media ) {
			$new .= '<Relationship Id="' . self::esc( $rid ) . '"'
				. ' Type="' . $image_type . '"'
				. ' Target="' . self::esc( $media['nom'] ) . '"/>';
		}
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. $kept . $new . '</Relationships>';
	}

	/** Le numéro de la dernière révision posée : chacune a le sien. */
	private $revisions = 0;

	/**
	 * Fait de ce document le suivi des modifications d'un autre : ce qui
	 * n'était pas dans « $ancien » paraît inséré, ce qui n'y est plus paraît
	 * supprimé, chaque révision signée de « $auteur » et datée.
	 *
	 * Les deux documents sont composés par la même fonction, d'après deux
	 * versions d'une même notice : on les rapproche paragraphe par
	 * paragraphe, puis mot par mot dans les paragraphes qui se répondent. Ce
	 * qui n'a pas changé reste tel que ce document l'a composé, liens
	 * compris. Un paragraphe supprimé garde son style et perd ses liens :
	 * ils désignaient les relations de l'autre document.
	 *
	 * Rien ici ne touche à la feuille de styles : les révisions sont des
	 * balises du texte, « w:ins » et « w:del », que Word montre et qu'on
	 * accepte ou refuse une à une.
	 */
	public function suivre_les_modifications( $ancien, $auteur, $quand ) {
		if ( ! ( $ancien instanceof self ) ) {
			return;
		}
		$auteur = self::une_ligne( $auteur );
		$marque = ' w:author="' . self::esc( '' !== $auteur ? $auteur : 'Relecture' ) . '"'
			. ' w:date="' . gmdate( 'Y-m-d\TH:i:s\Z', (int) $quand ) . '"';
		$avant  = array_values( $ancien->body );
		$apres  = array_values( $this->body );
		$cles_avant = array();
		foreach ( $avant as $paragraphe ) {
			$cles_avant[] = self::cle_de_paragraphe( $paragraphe, $ancien->links );
		}
		$cles_apres = array();
		foreach ( $apres as $paragraphe ) {
			$cles_apres[] = self::cle_de_paragraphe( $paragraphe, $this->links );
		}
		$operations   = self::aligner( $cles_avant, $cles_apres );
		// Une dernière égalité, vide : elle fait sortir ce qui attend encore.
		$operations[] = array( '=', -1, -1 );
		$corps   = array();
		$retires = array();
		$ajoutes = array();
		foreach ( $operations as $operation ) {
			if ( '-' === $operation[0] ) {
				$retires[] = $operation[1];
				continue;
			}
			if ( '+' === $operation[0] ) {
				$ajoutes[] = $operation[2];
				continue;
			}
			// Entre deux paragraphes inchangés, ceux qui ont disparu et ceux
			// qui sont apparus se répondent un à un, dans l'ordre.
			$combien = max( count( $retires ), count( $ajoutes ) );
			for ( $k = 0; $k < $combien; $k++ ) {
				$a = isset( $retires[ $k ] ) ? $avant[ $retires[ $k ] ] : null;
				$b = isset( $ajoutes[ $k ] ) ? $apres[ $ajoutes[ $k ] ] : null;
				if ( null !== $a && null !== $b && self::proprietes_de( $a ) === self::proprietes_de( $b ) ) {
					$corps[] = $this->paragraphe_compare( $a, $ancien->links, $b, $marque );
					continue;
				}
				if ( null !== $a ) {
					$corps[] = $this->paragraphe_entier( $a, $ancien->links, '-', $marque );
				}
				if ( null !== $b ) {
					$corps[] = $this->paragraphe_entier( $b, $this->links, '+', $marque );
				}
			}
			$retires = array();
			$ajoutes = array();
			if ( $operation[2] >= 0 ) {
				$corps[] = $apres[ $operation[2] ];
			}
		}
		$this->body = $corps;
	}

	/**
	 * Ce qui fait l'identité d'un paragraphe ou d'un fragment : son XML, où
	 * chaque lien est désigné par son adresse et non par son numéro de
	 * relation, qui n'est pas le même d'un document à l'autre.
	 */
	private static function cle_de_paragraphe( $xml, $liens ) {
		return (string) preg_replace_callback( '/ r:id="([^"]*)"/', function ( $m ) use ( $liens ) {
			return ' r:id="' . ( isset( $liens[ $m[1] ] ) ? self::esc( $liens[ $m[1] ] ) : $m[1] ) . '"';
		}, (string) $xml );
	}

	/** Les propriétés d'un paragraphe — son style, son cadre —, sans leur balise. */
	private static function proprietes_de( $paragraphe ) {
		return preg_match( '#^<w:p><w:pPr>(.*?)</w:pPr>#s', (string) $paragraphe, $m ) ? $m[1] : '';
	}

	/** Le contenu d'un paragraphe, sans sa balise ni ses propriétés. */
	private static function contenu_de( $paragraphe ) {
		$contenu = (string) preg_replace( '#^<w:p>(?:<w:pPr>.*?</w:pPr>)?#s', '', (string) $paragraphe, 1 );
		return (string) preg_replace( '#</w:p>$#', '', $contenu, 1 );
	}

	/**
	 * Un paragraphe en jetons : ses mots et les espaces qui les séparent,
	 * chacun avec la mise en forme de son fragment et le lien qui le porte.
	 * Un fragment qui n'est pas du texte — une image — fait un jeton
	 * indivisible.
	 */
	private static function jetons( $contenu, $liens ) {
		$jetons = array();
		if ( ! preg_match_all( '#<w:hyperlink r:id="([^"]*)">(.*?)</w:hyperlink>|<w:r>.*?</w:r>#s', (string) $contenu, $morceaux, PREG_SET_ORDER ) ) {
			return $jetons;
		}
		foreach ( $morceaux as $morceau ) {
			$rid   = isset( $morceau[1] ) ? (string) $morceau[1] : '';
			$suite = ( '' !== $rid && isset( $morceau[2] ) ) ? $morceau[2] : $morceau[0];
			$lien  = ( '' !== $rid && isset( $liens[ $rid ] ) ) ? (string) $liens[ $rid ] : '';
			if ( ! preg_match_all( '#<w:r>(.*?)</w:r>#s', $suite, $fragments ) ) {
				continue;
			}
			foreach ( $fragments[1] as $fragment ) {
				$forme = '';
				if ( preg_match( '#^<w:rPr>.*?</w:rPr>#s', $fragment, $p ) ) {
					$forme    = $p[0];
					$fragment = (string) substr( $fragment, strlen( $forme ) );
				}
				$reste = preg_replace( '#<w:t xml:space="preserve">[^<]*</w:t>|<w:br/>#', '', $fragment );
				if ( '' !== $reste ) {
					$entier   = '<w:r>' . $forme . $fragment . '</w:r>';
					$jetons[] = array( 'entier' => $entier, 'texte' => '', 'forme' => $forme, 'rid' => $rid,
						'cle' => "i\x00" . self::cle_de_paragraphe( $entier, $liens ) . "\x00" . $lien );
					continue;
				}
				preg_match_all( '#<w:t xml:space="preserve">([^<]*)</w:t>|<w:br/>#', $fragment, $textes, PREG_SET_ORDER );
				foreach ( $textes as $texte ) {
					$mots = ( '<w:br/>' === $texte[0] ) ? array( "\n" )
						: preg_split( '/( +)/', $texte[1], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
					foreach ( (array) $mots as $mot ) {
						$jetons[] = array( 'texte' => $mot, 'forme' => $forme, 'rid' => $rid,
							'cle' => "t\x00" . $mot . "\x00" . $forme . "\x00" . $lien );
					}
				}
			}
		}
		return $jetons;
	}

	/**
	 * Le plus long alignement de deux listes : une suite d'opérations
	 * { sorte, rang dans la première, rang dans la seconde }, la sorte étant
	 * « = » (commun), « - » (dans la première seule) ou « + » (dans la
	 * seconde seule), le rang absent valant -1.
	 *
	 * Le début et la fin communs s'écartent d'abord : une relecture touche
	 * quelques mots, et le reste se compare en un instant. Au-delà de
	 * 250 000 rapprochements, le milieu se donne pour remplacé d'un bloc —
	 * le document reste juste, seulement moins fin, et le serveur ne s'y
	 * épuise pas.
	 */
	private static function aligner( $a, $b ) {
		$a  = array_values( (array) $a );
		$b  = array_values( (array) $b );
		$na = count( $a );
		$nb = count( $b );
		$debut = 0;
		while ( $debut < $na && $debut < $nb && $a[ $debut ] === $b[ $debut ] ) {
			++$debut;
		}
		$fin = 0;
		while ( $fin < $na - $debut && $fin < $nb - $debut && $a[ $na - 1 - $fin ] === $b[ $nb - 1 - $fin ] ) {
			++$fin;
		}
		$operations = array();
		for ( $i = 0; $i < $debut; $i++ ) {
			$operations[] = array( '=', $i, $i );
		}
		$ma = $na - $debut - $fin;
		$mb = $nb - $debut - $fin;
		$i  = 0;
		$j  = 0;
		if ( $ma > 0 && $mb > 0 && $ma * $mb <= 250000 ) {
			$table = array_fill( 0, $ma + 1, array_fill( 0, $mb + 1, 0 ) );
			for ( $x = $ma - 1; $x >= 0; $x-- ) {
				for ( $y = $mb - 1; $y >= 0; $y-- ) {
					$table[ $x ][ $y ] = ( $a[ $debut + $x ] === $b[ $debut + $y ] )
						? $table[ $x + 1 ][ $y + 1 ] + 1
						: max( $table[ $x + 1 ][ $y ], $table[ $x ][ $y + 1 ] );
				}
			}
			while ( $i < $ma && $j < $mb ) {
				if ( $a[ $debut + $i ] === $b[ $debut + $j ] ) {
					$operations[] = array( '=', $debut + $i, $debut + $j );
					++$i;
					++$j;
				} elseif ( $table[ $i + 1 ][ $j ] >= $table[ $i ][ $j + 1 ] ) {
					$operations[] = array( '-', $debut + $i, -1 );
					++$i;
				} else {
					$operations[] = array( '+', -1, $debut + $j );
					++$j;
				}
			}
		}
		for ( ; $i < $ma; $i++ ) {
			$operations[] = array( '-', $debut + $i, -1 );
		}
		for ( ; $j < $mb; $j++ ) {
			$operations[] = array( '+', -1, $debut + $j );
		}
		for ( $k = 0; $k < $fin; $k++ ) {
			$operations[] = array( '=', $na - $fin + $k, $nb - $fin + $k );
		}
		return $operations;
	}

	/**
	 * Des jetons rendus en fragments : ceux qui se suivent avec la même
	 * sorte, la même forme et le même lien n'en font qu'un. « $suite » est
	 * une liste de { sorte, jeton } ; un jeton supprimé sort dans « w:del »,
	 * hors de tout lien, un jeton inséré dans « w:ins ».
	 */
	private function rendre_les_jetons( $suite, $marque ) {
		$xml    = '';
		$ouvert = '';
		$n      = count( $suite );
		$i      = 0;
		while ( $i < $n ) {
			$sorte = $suite[ $i ][0];
			$jeton = $suite[ $i ][1];
			$rid   = ( '-' === $sorte ) ? '' : $jeton['rid'];
			if ( $rid !== $ouvert ) {
				$xml   .= ( '' !== $ouvert ? '</w:hyperlink>' : '' ) . ( '' !== $rid ? '<w:hyperlink r:id="' . self::esc( $rid ) . '">' : '' );
				$ouvert = $rid;
			}
			if ( isset( $jeton['entier'] ) ) {
				// Une image supprimée ne se montre pas : sa relation était
				// celle de l'autre document.
				if ( '+' === $sorte ) {
					$xml .= '<w:ins w:id="' . ( ++$this->revisions ) . '"' . $marque . '>' . $jeton['entier'] . '</w:ins>';
				} elseif ( '=' === $sorte ) {
					$xml .= $jeton['entier'];
				}
				++$i;
				continue;
			}
			$balise = ( '-' === $sorte ) ? 'w:delText' : 'w:t';
			$texte  = '';
			$tampon = '';
			while ( $i < $n && $suite[ $i ][0] === $sorte && ! isset( $suite[ $i ][1]['entier'] )
				&& $suite[ $i ][1]['forme'] === $jeton['forme'] && ( ( '-' === $sorte ) ? '' : $suite[ $i ][1]['rid'] ) === $rid ) {
				if ( "\n" === $suite[ $i ][1]['texte'] ) {
					if ( '' !== $tampon ) {
						$texte .= '<' . $balise . ' xml:space="preserve">' . $tampon . '</' . $balise . '>';
						$tampon = '';
					}
					$texte .= '<w:br/>';
				} else {
					$tampon .= $suite[ $i ][1]['texte'];
				}
				++$i;
			}
			if ( '' !== $tampon ) {
				$texte .= '<' . $balise . ' xml:space="preserve">' . $tampon . '</' . $balise . '>';
			}
			$fragment = '<w:r>' . $jeton['forme'] . $texte . '</w:r>';
			if ( '+' === $sorte ) {
				$fragment = '<w:ins w:id="' . ( ++$this->revisions ) . '"' . $marque . '>' . $fragment . '</w:ins>';
			} elseif ( '-' === $sorte ) {
				$fragment = '<w:del w:id="' . ( ++$this->revisions ) . '"' . $marque . '>' . $fragment . '</w:del>';
			}
			$xml .= $fragment;
		}
		return $xml . ( '' !== $ouvert ? '</w:hyperlink>' : '' );
	}

	/**
	 * Un paragraphe entièrement inséré (« + ») ou supprimé (« - ») : sa
	 * marque de fin porte la révision, et tout son texte avec elle.
	 */
	private function paragraphe_entier( $paragraphe, $liens, $sorte, $marque ) {
		$trace = '<w:rPr><w:' . ( '+' === $sorte ? 'ins' : 'del' ) . ' w:id="' . ( ++$this->revisions ) . '"' . $marque . '/></w:rPr>';
		$suite = array();
		foreach ( self::jetons( self::contenu_de( $paragraphe ), $liens ) as $jeton ) {
			$suite[] = array( $sorte, $jeton );
		}
		return '<w:p><w:pPr>' . self::proprietes_de( $paragraphe ) . $trace . '</w:pPr>'
			. $this->rendre_les_jetons( $suite, $marque ) . '</w:p>';
	}

	/**
	 * Un paragraphe modifié, mot par mot : ce qui est commun reste, le reste
	 * est supprimé ou inséré. Deux paragraphes qui n'ont presque rien de
	 * commun ne se répondent pas : l'un sort supprimé, l'autre inséré.
	 */
	private function paragraphe_compare( $avant, $liens_avant, $apres, $marque ) {
		$ja = self::jetons( self::contenu_de( $avant ), $liens_avant );
		$jb = self::jetons( self::contenu_de( $apres ), $this->links );
		$operations = self::aligner( array_column( $ja, 'cle' ), array_column( $jb, 'cle' ) );
		$communs    = 0;
		foreach ( $operations as $operation ) {
			if ( '=' === $operation[0] ) {
				++$communs;
			}
		}
		if ( $communs * 4 < min( count( $ja ), count( $jb ) ) ) {
			return $this->paragraphe_entier( $avant, $liens_avant, '-', $marque )
				. $this->paragraphe_entier( $apres, $this->links, '+', $marque );
		}
		$suite = array();
		foreach ( $operations as $operation ) {
			$suite[] = ( '-' === $operation[0] )
				? array( '-', $ja[ $operation[1] ] )
				: array( $operation[0], $jb[ $operation[2] ] );
		}
		$proprietes = self::proprietes_de( $apres );
		return '<w:p>' . ( '' !== $proprietes ? '<w:pPr>' . $proprietes . '</w:pPr>' : '' )
			. $this->rendre_les_jetons( $suite, $marque ) . '</w:p>';
	}

	/**
	 * Liste des styles de paragraphe reconnus, utile au diagnostic.
	 */
	public function known_styles() {
		return array_keys( $this->styles );
	}

	/**
	 * Liste des styles de caractère reconnus.
	 */
	public function known_char_styles() {
		return array_keys( $this->char_styles );
	}
}
