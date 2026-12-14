<?php
/**
 * La correspondance des blocs de la notice avec les styles Métopes, en
 * réglages.
 *
 * Chaque bloc — le titre, la nature, l'année, une légende, le nom d'un
 * responsable — sortait sous un style écrit dans le code. Or certaines
 * correspondances sont des questions ouvertes avec Métopes : le numéro
 * d'autorisation partage le style du code national d'opération, le bloc de
 * responsabilité se colle au texte au lieu d'avoir son paragraphe. Les voici
 * réglables, bloc par bloc, parmi les styles que la feuille installée porte
 * vraiment, avec la correspondance actuelle par défaut.
 *
 * La feuille suit la version de Métopes choisie à l'onglet « Feuille de
 * styles » : 3.1, celle des débuts, ou 3.2, qui nomme autrement les titres de
 * rubrique et de notice. Les titres ont donc une correspondance d'origine par
 * version, et les choix qu'on en fait se rangent à part pour chacune : en
 * passant de l'une à l'autre et retour, chacune retrouve les siens. Les
 * autres blocs ont la même correspondance d'origine dans les deux versions,
 * et un seul choix.
 *
 * @package notice-archeomed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notice_Archeomed_Styles {

	/** La clé, dans l'option du plugin, qui porte les choix enregistrés. */
	const CLE = 'styles';

	/**
	 * La clé des choix de titres faits sous la 3.2. Ceux de la 3.1 restent
	 * sous « styles », où ils ont toujours été : rien ne bouge pour une
	 * installation qui ne change pas de version.
	 */
	const CLE_32 = 'styles_32';

	/** La clé, dans l'option du plugin, de la version de Métopes suivie. */
	const OPTION_VERSION = 'metopes_version';

	/** Les versions de la feuille Métopes que le plugin sait suivre. */
	const VERSIONS = array( '3.1', '3.2' );

	/** La version suivie tant qu'on n'en a pas choisi d'autre. */
	const VERSION_PAR_DEFAUT = '3.1';

	/**
	 * Les correspondances d'origine des titres pour chaque version autre que
	 * la 3.1, dont celles du catalogue font foi. Les titres se rangent à part
	 * par version (`a_part`), même quand leur correspondance d'origine est
	 * la même.
	 *
	 * La 3.2 garde les titres de la 3.1. Son modèle porte bien « Titre
	 * 2-rubrique », « Titre 2-sous-rubrique » et « Titre 3-notice », mais sa
	 * conversion ne les lit pas comme rubrique et notice : la division ne
	 * prend de sous-type que d'un style « +surcharge », et la rubrique sous
	 * « Titre 2 » saute un niveau. Essayé le 14 décembre 2026 sur la
	 * conversion Word de Métopes 3.2.1 : ni rubrique ni notice, et le XML est
	 * refusé. Or la chaîne OpenEdition des chroniques exige ces deux
	 * divisions. Avec « TEI_Titre 1+rubrique » et « TEI_Titre 2+notice », que
	 * le modèle 3.2 porte aussi, elles y sont.
	 */
	const DEFAUTS_PAR_VERSION = array(
		'3.2' => array(
			'rubrique'      => 'Title',
			'sous_rubrique' => 'TEI_Titre 1+rubrique',
			'titre_notice'  => 'TEI_Titre 2+notice',
			'renvoi'        => 'TEI_Titre 2+notice',
		),
	);

	/**
	 * Le choix « collé au texte » du bloc de responsabilité : il n'a pas de
	 * paragraphe à lui, il suit le dernier paragraphe de la notice.
	 */
	const COLLE_AU_TEXTE = '';

	/**
	 * Le choix « aucun paragraphe » d'un bloc facultatif : le texte
	 * alternatif d'une figure reste alors dans l'image seule.
	 */
	const AUCUN = '';

	/** Les choix lus une fois par requête. */
	private static $enregistres = null;

	/** Les styles de la feuille installée, lus une fois par requête. */
	private static $feuille = null;

	/** La version suivie, lue une fois par requête. */
	private static $version = null;

	/**
	 * Le catalogue : groupes, puis blocs. « type » dit si le bloc est un
	 * paragraphe ou une suite de caractères dans un paragraphe.
	 */
	public static function catalogue() {
		return array(
			'tete' => array(
				'titre'  => 'La tête de la notice et du fascicule',
				'blocs'  => array(
					'rubrique'      => array( 'libelle' => 'Rubrique (tête de fascicule)', 'type' => 'paragraphe', 'defaut' => 'Title' ),
					'sous_rubrique' => array( 'libelle' => 'Sous-rubrique (famille d’opérations)', 'type' => 'paragraphe', 'defaut' => 'TEI_Titre 1+rubrique' ),
					'titre_notice'  => array( 'libelle' => 'Titre de la notice : commune (département). Lieu-dit', 'type' => 'paragraphe', 'defaut' => 'TEI_Titre 2+notice' ),
					'renvoi'        => array( 'libelle' => 'Renvoi vers une autre rubrique (fascicule)', 'type' => 'paragraphe', 'defaut' => 'TEI_Titre 2+notice' ),
				),
			),
			'metadonnees' => array(
				'titre'  => 'Les métadonnées de l’opération',
				'blocs'  => array(
					'nature'           => array( 'libelle' => 'Nature de l’opération', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_fieldwork_method' ),
					'autres_lieux'     => array( 'libelle' => 'Autres lieux', 'type' => 'paragraphe', 'defaut' => 'TEI_keywords_subjects:geography' ),
					'periodes'         => array( 'libelle' => 'Période historique', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_keywords_subjects:chronology' ),
					'annee'            => array( 'libelle' => 'Année de l’opération', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_fieldwork_year' ),
					'num_autorisation' => array( 'libelle' => 'Numéro d’autorisation', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_IDpatriarche' ),
					'id_patriarche'    => array( 'libelle' => 'Code national d’opération Patriarche', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_IDpatriarche' ),
					'rapport'          => array( 'libelle' => 'Rapport final (lien)', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_reportlink' ),
					'donnees'          => array( 'libelle' => 'Jeu de données (lien)', 'type' => 'paragraphe', 'defaut' => 'TEI_linked_data' ),
					'organismes'       => array( 'libelle' => 'Organisme(s) porteur(s) de l’opération', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_holder' ),
					'mots_cles'        => array( 'libelle' => 'Mots-clés', 'type' => 'paragraphe', 'defaut' => 'TEI_archeoCHR_keywords_subjects' ),
				),
			),
			'texte' => array(
				'titre'  => 'Le texte et les responsabilités',
				'blocs'  => array(
					'texte'           => array( 'libelle' => 'Texte de la notice', 'type' => 'paragraphe', 'defaut' => 'Normal' ),
					// L'unique niveau d'intertitre du texte, « Titre 3 » de
					// Word, nommé « heading 3 » dans la feuille. En 3.1, le
					// titre de la notice est de niveau 2 et l'intertitre vient
					// dessous. En 3.2, le titre de la notice prend lui-même le
					// niveau 3 : la correspondance d'origine reste celle-ci,
					// que la rédaction peut changer ici.
					'intertitre_1'    => array( 'libelle' => 'Intertitre du texte', 'type' => 'paragraphe', 'defaut' => 'heading 3' ),
					// Un élément de liste à puces : le « Paragraphe de liste »
					// que Word pose avec ses puces, et que la conversion
					// Métopes attend.
					'liste'           => array( 'libelle' => 'Élément de liste du texte', 'type' => 'paragraphe', 'defaut' => 'List Paragraph' ),
					'responsabilites' => array( 'libelle' => 'Bloc de responsabilité « (Responsable de l’opération : … ; …) »', 'type' => 'paragraphe', 'defaut' => self::COLLE_AU_TEXTE, 'colle' => true ),
					'responsable'     => array( 'libelle' => 'Nom du responsable', 'type' => 'caractere', 'defaut' => 'TEI_archeoCHR_name:fld' ),
					'coresponsable'   => array( 'libelle' => 'Nom du co-responsable', 'type' => 'caractere', 'defaut' => 'TEI_archeoCHR_name:fld' ),
					'coauteur'        => array( 'libelle' => 'Nom du co-auteur', 'type' => 'caractere', 'defaut' => 'TEI_archeoCHR_name:aut' ),
					'affiliation'     => array( 'libelle' => 'Institution de rattachement', 'type' => 'caractere', 'defaut' => 'TEI_archeoCHR_aff_inline' ),
				),
			),
			'figures' => array(
				'titre'  => 'Les figures',
				'blocs'  => array(
					'figure_debut'   => array( 'libelle' => 'Ouverture du bloc de figure', 'type' => 'paragraphe', 'defaut' => 'TEI_figure_start' ),
					'figure_image'   => array( 'libelle' => 'Image', 'type' => 'paragraphe', 'defaut' => 'Normal' ),
					// Le texte alternatif est toujours dans l'image, en texte de
					// remplacement de Word, et la conversion Métopes l'en tire
					// pour la description de la figure. Ce paragraphe, sous
					// l'image, ne paraît que si la rédaction lui choisit un
					// style : il doublerait ce que l'image porte déjà.
					'figure_alttext' => array( 'libelle' => 'Texte alternatif de l’image, répété en paragraphe sous elle (l’image le porte déjà, et Métopes l’en tire : « aucun » conseillé)', 'type' => 'paragraphe', 'defaut' => self::AUCUN, 'aucun' => true ),
					'figure_titre'   => array( 'libelle' => 'Titre de la figure', 'type' => 'paragraphe', 'defaut' => 'TEI_figure_title' ),
					'figure_numero'  => array( 'libelle' => 'Numéro « Fig. 1 » dans le titre', 'type' => 'caractere', 'defaut' => 'TEI_figure_num_inline' ),
					'figure_legende' => array( 'libelle' => 'Légende', 'type' => 'paragraphe', 'defaut' => 'TEI_figure_caption' ),
					// La description détaillée suit la légende, sous son style,
					// derrière « Description : ». La 3.2 a un style à elle,
					// « TEI_figure_description », qu'on peut choisir ici ; le
					// mot d'annonce reste, la conversion le garde en tête du
					// paragraphe.
					'figure_description' => array( 'libelle' => 'Description détaillée, en fin de légende', 'type' => 'paragraphe', 'defaut' => 'TEI_figure_caption' ),
					'figure_credits' => array( 'libelle' => 'Crédits', 'type' => 'paragraphe', 'defaut' => 'TEI_figure_credits' ),
					'figure_fin'     => array( 'libelle' => 'Fermeture du bloc de figure', 'type' => 'paragraphe', 'defaut' => 'TEI_figure_end' ),
				),
			),
			'liens' => array(
				'titre'  => 'Les liens',
				'blocs'  => array(
					'lien' => array( 'libelle' => 'Lien (ARK, adresse, rapport)', 'type' => 'caractere', 'defaut' => 'Hyperlink' ),
				),
			),
		);
	}

	/** Tous les blocs, à plat, par leur clé. */
	public static function definitions() {
		$tous = array();
		foreach ( self::catalogue() as $groupe ) {
			foreach ( $groupe['blocs'] as $cle => $bloc ) {
				$tous[ $cle ] = $bloc;
			}
		}
		return $tous;
	}

	/**
	 * La version de Métopes suivie : celle des réglages, ou la 3.1. On la lit
	 * dans l'option passée, sinon dans celle du site.
	 */
	public static function version( $options = null ) {
		if ( null !== $options ) {
			return ( is_array( $options ) && isset( $options[ self::OPTION_VERSION ] )
				&& in_array( (string) $options[ self::OPTION_VERSION ], self::VERSIONS, true ) )
				? (string) $options[ self::OPTION_VERSION ] : self::VERSION_PAR_DEFAUT;
		}
		if ( null === self::$version ) {
			self::$version = self::version( get_option( Notice_Archeomed_Settings::OPTION_NAME, array() ) );
		}
		return self::$version;
	}

	/** La correspondance d'origine d'un bloc dans une version, la suivie par défaut. */
	public static function defaut( $cle, $version = null ) {
		$version     = null === $version ? self::version() : $version;
		$definitions = self::definitions();
		$par_version = self::DEFAUTS_PAR_VERSION;
		if ( isset( $par_version[ $version ][ $cle ] ) ) {
			return $par_version[ $version ][ $cle ];
		}
		return isset( $definitions[ $cle ] ) ? $definitions[ $cle ]['defaut'] : '';
	}

	/** Les blocs dont la correspondance d'origine change avec la version. */
	public static function blocs_par_version() {
		$cles = array();
		foreach ( self::DEFAUTS_PAR_VERSION as $defauts ) {
			$cles = array_merge( $cles, array_keys( $defauts ) );
		}
		return array_values( array_unique( $cles ) );
	}

	/** Le choix d'un bloc se range-t-il à part pour cette version ? */
	private static function a_part( $cle, $version ) {
		return self::VERSION_PAR_DEFAUT !== $version && in_array( $cle, self::blocs_par_version(), true );
	}

	/** Une entrée de l'option, si c'est un tableau. */
	private static function tableau( $options, $cle ) {
		return ( is_array( $options ) && isset( $options[ $cle ] ) && is_array( $options[ $cle ] ) ) ? $options[ $cle ] : array();
	}

	/**
	 * Les choix enregistrés qui valent pour une version : les titres de
	 * cette version, et les autres blocs, communs aux deux.
	 */
	public static function choix_de( $options, $version ) {
		$choix = array();
		foreach ( self::tableau( $options, self::CLE ) as $cle => $style ) {
			if ( ! self::a_part( $cle, $version ) ) {
				$choix[ $cle ] = $style;
			}
		}
		if ( self::VERSION_PAR_DEFAUT !== $version ) {
			foreach ( self::tableau( $options, self::CLE_32 ) as $cle => $style ) {
				if ( self::a_part( $cle, $version ) ) {
					$choix[ $cle ] = $style;
				}
			}
		}
		return $choix;
	}

	/**
	 * Range dans l'option les choix d'une version : les titres sous la clé
	 * de la version, le reste sous la clé commune. Les titres de l'autre
	 * version ne bougent pas.
	 */
	public static function ranger( $options, $choix, $version ) {
		$options = is_array( $options ) ? $options : array();
		$commun  = self::tableau( $options, self::CLE );
		$propres = self::tableau( $options, self::CLE_32 );
		foreach ( array_keys( self::definitions() ) as $cle ) {
			if ( self::a_part( $cle, $version ) ) {
				if ( array_key_exists( $cle, $choix ) ) {
					$propres[ $cle ] = (string) $choix[ $cle ];
				} else {
					unset( $propres[ $cle ] );
				}
			} elseif ( array_key_exists( $cle, $choix ) ) {
				$commun[ $cle ] = (string) $choix[ $cle ];
			} else {
				unset( $commun[ $cle ] );
			}
		}
		$options[ self::CLE ] = $commun;
		if ( self::VERSION_PAR_DEFAUT !== $version ) {
			$options[ self::CLE_32 ] = $propres;
		}
		return $options;
	}

	/**
	 * Rétablit les correspondances d'origine de la version suivie, et d'elle
	 * seule : les titres choisis pour l'autre version restent.
	 */
	public static function retablir( $options, $version ) {
		$options = is_array( $options ) ? $options : array();
		if ( self::VERSION_PAR_DEFAUT === $version ) {
			unset( $options[ self::CLE ] );
			return $options;
		}
		unset( $options[ self::CLE_32 ] );
		$commun = self::tableau( $options, self::CLE );
		foreach ( array_keys( $commun ) as $cle ) {
			if ( ! in_array( $cle, self::blocs_par_version(), true ) ) {
				unset( $commun[ $cle ] );
			}
		}
		if ( empty( $commun ) ) {
			unset( $options[ self::CLE ] );
		} else {
			$options[ self::CLE ] = $commun;
		}
		return $options;
	}

	/** Le choix enregistré d'un bloc pour la version suivie, ou null. */
	public static function choisi( $cle ) {
		if ( null === self::$enregistres ) {
			$options           = get_option( Notice_Archeomed_Settings::OPTION_NAME, array() );
			self::$enregistres = self::choix_de( $options, self::version() );
		}
		return array_key_exists( $cle, self::$enregistres ) ? (string) self::$enregistres[ $cle ] : null;
	}

	/**
	 * Le choix enregistré d'un bloc que la feuille en service ne porte pas,
	 * ou une chaîne vide. Le bloc sort alors sous sa correspondance
	 * d'origine : un choix fait pour une version, absent de l'autre, ne
	 * laisse pas le paragraphe en Normal.
	 */
	public static function choix_absent( $cle ) {
		$choisi      = self::choisi( $cle );
		$definitions = self::definitions();
		if ( null === $choisi || '' === $choisi || ! isset( $definitions[ $cle ] ) ) {
			return '';
		}
		$feuille = self::styles_de_la_feuille();
		$liste   = $feuille[ $definitions[ $cle ]['type'] ];
		// Une feuille illisible ne juge de rien : le choix vaut tel quel.
		return ( ! empty( $liste ) && ! in_array( $choisi, $liste, true ) ) ? $choisi : '';
	}

	/**
	 * Le style d'un bloc : celui que la rédaction a choisi, s'il est dans la
	 * feuille en service, ou la correspondance d'origine de la version.
	 */
	public static function de( $cle ) {
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $cle ] ) ) {
			return '';
		}
		$choisi = self::choisi( $cle );
		if ( null === $choisi || '' !== self::choix_absent( $cle ) ) {
			return self::defaut( $cle );
		}
		return $choisi;
	}

	/**
	 * Ce que dit le choix vide d'un bloc, ou une chaîne vide s'il n'en a
	 * pas : collé au texte, ou sans paragraphe.
	 */
	public static function libelle_du_vide( $bloc ) {
		if ( ! empty( $bloc['colle'] ) ) {
			return 'collé à la fin du texte, entre parenthèses';
		}
		if ( ! empty( $bloc['aucun'] ) ) {
			return 'aucun paragraphe : dans l’image seulement';
		}
		return '';
	}

	/** Le bloc de responsabilité a-t-il son propre paragraphe ? */
	public static function responsabilites_a_part() {
		return self::COLLE_AU_TEXTE !== self::de( 'responsabilites' );
	}

	/**
	 * Le nom qu'une zone de blocs d'index porte dans « rend » : le style du
	 * paragraphe sans son préfixe « TEI_ », comme la chaîne le lit.
	 */
	public static function rend( $cle ) {
		return (string) preg_replace( '/^TEI_/', '', self::de( $cle ) );
	}

	/**
	 * Les styles de la feuille installée, par type, noms affichés. Le style
	 * « à supprimer » s'y ajoute : il n'est pas dans la feuille, le plugin
	 * l'injecte à l'écriture.
	 */
	public static function styles_de_la_feuille() {
		if ( null === self::$feuille ) {
			self::$feuille = array( 'paragraphe' => array(), 'caractere' => array() );
			if ( class_exists( 'Notice_Archeomed_DOCX' ) && class_exists( 'Notice_Archeomed_Pactols' ) ) {
				$doc = new Notice_Archeomed_DOCX( Notice_Archeomed_Pactols::feuille_de_style( 'docx' ) );
				if ( $doc->is_ready() ) {
					self::$feuille = array(
						'paragraphe' => $doc->noms_des_styles( 'paragraphe' ),
						'caractere'  => $doc->noms_des_styles( 'caractere' ),
					);
				}
			}
		}
		return self::$feuille;
	}

	/**
	 * Les choix soumis, nettoyés : un style doit être du bon type et exister
	 * dans la feuille, sans quoi le bloc sortirait en Normal sans rien dire.
	 * Un choix refusé garde la valeur d'avant. Un choix laissé tel quel le
	 * reste, même absent de la feuille en service : il a pu être fait pour
	 * l'autre version, et revient avec elle. La correspondance d'origine se
	 * juge dans la version suivie.
	 */
	public static function nettoyer( $soumis, $avant = array(), $version = null ) {
		$version = null === $version ? self::version() : $version;
		$feuille = self::styles_de_la_feuille();
		$propres = is_array( $avant ) ? $avant : array();
		$refuses = array();
		foreach ( self::definitions() as $cle => $bloc ) {
			if ( ! isset( $soumis[ $cle ] ) || ! is_scalar( $soumis[ $cle ] ) ) {
				continue;
			}
			$style = (string) $soumis[ $cle ];
			$admis = in_array( $style, $feuille[ $bloc['type'] ], true )
				|| ( ! empty( $bloc['colle'] ) && self::COLLE_AU_TEXTE === $style )
				|| ( ! empty( $bloc['aucun'] ) && self::AUCUN === $style );
			$garde = array_key_exists( $cle, $propres ) && $style === (string) $propres[ $cle ];
			if ( ! $admis && ! $garde && ! empty( $feuille[ $bloc['type'] ] ) ) {
				$refuses[] = $bloc['libelle'];
				continue;
			}
			if ( $style === self::defaut( $cle, $version ) ) {
				unset( $propres[ $cle ] );   // la correspondance d'origine n'a pas à être retenue
			} else {
				$propres[ $cle ] = $style;
			}
		}
		return array( $propres, $refuses );
	}

	/**
	 * Enregistre les choix soumis pour la version suivie : rend l'option
	 * mise à jour et les blocs refusés.
	 */
	public static function enregistrer( $options, $soumis ) {
		$version = self::version( $options );
		list( $choix, $refuses ) = self::nettoyer( is_array( $soumis ) ? $soumis : array(), self::choix_de( $options, $version ), $version );
		return array( self::ranger( $options, $choix, $version ), $refuses );
	}

	/** Oublie ce qui a été lu : après un enregistrement, ou dans les essais. */
	public static function oublier() {
		self::$enregistres = null;
		self::$feuille     = null;
		self::$version     = null;
	}
}
