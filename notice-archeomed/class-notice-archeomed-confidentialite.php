<?php
/**
 * Les données personnelles des auteurs, vues par les outils de WordPress.
 *
 * Une notice porte des noms, des institutions et des adresses de courriel.
 * WordPress sait exporter et effacer les données d'une personne, à sa
 * demande, à condition que l'extension le lui apprenne : c'est ici.
 *
 * L'effacement ne supprime rien. Une notice est une archive éditoriale,
 * publiée ou à publier ; l'ôter à la demande d'un co-auteur est une décision
 * de la rédaction, non d'un bouton. L'outil le dit et laisse les notices.
 * L'exportation, elle, rend à la personne ce qu'on a d'elle.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notice_Archeomed_Confidentialite {

	/** Combien de notices un passage de l'exportation lit. */
	const PAR_PAGE = 50;

	/** Les rôles de la saisie, avec les champs qui les portent. */
	const ROLES = array(
		'Responsable d’opération' => array( 'resp_prenom', 'resp_nom', 'resp_email', 'resp_inst' ),
		'Co-responsable'          => array( 'coresp_prenom', 'coresp_nom', 'coresp_email', 'coresp_inst' ),
		'Co-auteur'               => array( 'coauteur_prenom', 'coauteur_nom', 'coauteur_email', 'coauteur_inst' ),
		// Qui a déposé pour le responsable n'a pas d'institution ; avant la
		// version 3.81, il ne laissait que son adresse.
		'Personne ayant déposé'   => array( 'deposant_prenom', 'deposant_nom', 'deposant_email', '' ),
	);

	public function __construct() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'declarer_l_exportation' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'declarer_l_effacement' ) );
		add_action( 'admin_init', array( $this, 'proposer_le_texte' ) );
	}

	public function declarer_l_exportation( $exportateurs ) {
		$exportateurs['notice-archeomed'] = array(
			'exporter_friendly_name' => __( 'Notices d’archéologie médiévale', 'notice-archeomed' ),
			'callback'               => array( $this, 'exporter' ),
		);
		return $exportateurs;
	}

	public function declarer_l_effacement( $effaceurs ) {
		$effaceurs['notice-archeomed'] = array(
			'eraser_friendly_name' => __( 'Notices d’archéologie médiévale', 'notice-archeomed' ),
			'callback'             => array( $this, 'effacer' ),
		);
		return $effaceurs;
	}

	/**
	 * Les notices où figure l'adresse, avec le rôle de la personne : celle du
	 * responsable, du co-responsable ou du co-auteur.
	 */
	public function notices_de( $courriel, $page = 1 ) {
		$courriel = strtolower( trim( (string) $courriel ) );
		$trouvees = array();
		if ( '' === $courriel ) {
			return array( $trouvees, true );
		}
		$ids = get_posts( array(
			'post_type'      => Notice_Archeomed_File::CPT,
			'post_status'    => 'any',
			'posts_per_page' => self::PAR_PAGE,
			'paged'          => max( 1, (int) $page ),
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		) );
		foreach ( $ids as $id ) {
			$donnees = get_post_meta( $id, '_na_donnees', true );
			if ( ! is_array( $donnees ) ) {
				continue;
			}
			foreach ( self::ROLES as $role => $champs ) {
				if ( isset( $donnees[ $champs[2] ] ) && strtolower( trim( (string) $donnees[ $champs[2] ] ) ) === $courriel ) {
					$trouvees[] = array( 'id' => (int) $id, 'role' => $role, 'champs' => $champs, 'donnees' => $donnees );
				}
			}
		}
		return array( $trouvees, count( $ids ) < self::PAR_PAGE );
	}

	/** L'exportation que WordPress demande, page après page. */
	public function exporter( $courriel, $page = 1 ) {
		list( $trouvees, $fini ) = $this->notices_de( $courriel, $page );
		$export = array();
		foreach ( $trouvees as $t ) {
			$d    = $t['donnees'];
			$ligne = function ( $cle ) use ( $d ) {
				return isset( $d[ $cle ] ) && is_scalar( $d[ $cle ] ) ? (string) $d[ $cle ] : '';
			};
			$export[] = array(
				'group_id'    => 'na_notices',
				'group_label' => __( 'Notices déposées', 'notice-archeomed' ),
				'item_id'     => 'na-notice-' . $t['id'] . '-' . sanitize_key( $t['role'] ),
				'data'        => array(
					array( 'name' => __( 'Notice', 'notice-archeomed' ), 'value' => get_the_title( $t['id'] ) ),
					array( 'name' => __( 'Référence', 'notice-archeomed' ), 'value' => (string) get_post_meta( $t['id'], '_na_reference', true ) ),
					array( 'name' => __( 'Rôle', 'notice-archeomed' ), 'value' => $t['role'] ),
					array( 'name' => __( 'Prénom', 'notice-archeomed' ), 'value' => $ligne( $t['champs'][0] ) ),
					array( 'name' => __( 'Nom', 'notice-archeomed' ), 'value' => $ligne( $t['champs'][1] ) ),
					array( 'name' => __( 'Adresse de courriel', 'notice-archeomed' ), 'value' => $ligne( $t['champs'][2] ) ),
					array( 'name' => __( 'Institution', 'notice-archeomed' ), 'value' => $ligne( $t['champs'][3] ) ),
					array( 'name' => __( 'Reçue le', 'notice-archeomed' ), 'value' => get_the_date( 'Y-m-d', $t['id'] ) ),
				),
			);
		}
		// Ce que la coordination a écrit aux auteurs d'une notice, et ce
		// qu'ils ont répondu : une fois par notice, quel que soit le rôle
		// sous lequel l'adresse y figure.
		$vues = array();
		foreach ( $trouvees as $t ) {
			if ( isset( $vues[ $t['id'] ] ) ) {
				continue;
			}
			$vues[ $t['id'] ] = true;
			$export = array_merge( $export, $this->echanges_de( (int) $t['id'] ) );
		}
		// Ce qu'un coordinateur a écrit aux auteurs, s'il a un compte à
		// cette adresse, et les réponses qu'il en a reçues. Une fois, à la
		// première page : la recherche ne passe pas par les notices.
		if ( 1 === max( 1, (int) $page ) ) {
			$export = array_merge( $export, $this->messages_du_coordinateur( $courriel ) );
		}
		// La ligne que l'annuaire garde des notices purgées ou supprimées : elle
		// porte encore l'adresse, le nom et l'institution. Une fois, à la
		// première page.
		$gardees = Notice_Archeomed_Annuaire::gardees();
		$cle     = strtolower( trim( (string) $courriel ) );
		if ( 1 === max( 1, (int) $page ) && '' !== $cle && isset( $gardees[ $cle ] ) && is_array( $gardees[ $cle ] ) ) {
			$g        = $gardees[ $cle ];
			$valeur   = function ( $champ ) use ( $g ) {
				return isset( $g[ $champ ] ) && is_scalar( $g[ $champ ] ) ? (string) $g[ $champ ] : '';
			};
			$export[] = array(
				'group_id'    => 'na_annuaire',
				'group_label' => __( 'Annuaire des auteurs', 'notice-archeomed' ),
				'item_id'     => 'na-annuaire-garde',
				'data'        => array(
					array( 'name' => __( 'Prénom', 'notice-archeomed' ), 'value' => $valeur( 'prenom' ) ),
					array( 'name' => __( 'Nom', 'notice-archeomed' ), 'value' => $valeur( 'nom' ) ),
					array( 'name' => __( 'Adresse de courriel', 'notice-archeomed' ), 'value' => $valeur( 'courriel' ) ),
					array( 'name' => __( 'Institution', 'notice-archeomed' ), 'value' => $valeur( 'institution' ) ),
					array( 'name' => __( 'Notices', 'notice-archeomed' ), 'value' => implode( ', ', array_map( 'strval', isset( $g['notices'] ) ? (array) $g['notices'] : array() ) ) ),
				),
			);
		}
		return array( 'data' => $export, 'done' => $fini );
	}

	/**
	 * Les échanges d'une notice avec la coordination : chaque message écrit
	 * à ses auteurs, puis chaque correction faite à la demande d'un
	 * coordinateur, avec son message et la réponse.
	 *
	 * Les messages se lisent au journal, non dans la demande : une demande
	 * annulée ou échue n'en garde rien ailleurs, et le message, qui nomme
	 * son destinataire, restait hors de l'exportation.
	 */
	private function echanges_de( $id ) {
		$lignes = array();
		foreach ( self::messages_au_journal( $id ) as $n => $ligne ) {
			$lignes[] = array(
				'group_id'    => 'na_echanges',
				'group_label' => __( 'Échanges avec la coordination', 'notice-archeomed' ),
				'item_id'     => 'na-message-' . $id . '-' . (int) $n,
				'data'        => array(
					array( 'name' => __( 'Notice', 'notice-archeomed' ), 'value' => get_the_title( $id ) ),
					array( 'name' => __( 'Message de la coordination', 'notice-archeomed' ), 'value' => $ligne['message'] ),
					array( 'name' => __( 'Écrit par', 'notice-archeomed' ), 'value' => $ligne['par'] ),
					array( 'name' => __( 'Le', 'notice-archeomed' ), 'value' => $ligne['le'] ),
				),
			);
		}
		foreach ( (array) get_post_meta( $id, Notice_Archeomed_Demande::META_REPONSE, false ) as $n => $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$lignes[] = array(
				'group_id'    => 'na_echanges',
				'group_label' => __( 'Échanges avec la coordination', 'notice-archeomed' ),
				'item_id'     => 'na-reponse-' . $id . '-' . (int) $n,
				'data'        => array(
					array( 'name' => __( 'Notice', 'notice-archeomed' ), 'value' => get_the_title( $id ) ),
					array( 'name' => __( 'Message de la coordination', 'notice-archeomed' ), 'value' => isset( $r['message'] ) ? (string) $r['message'] : '' ),
					array( 'name' => __( 'Corrigée par', 'notice-archeomed' ), 'value' => isset( $r['par'] ) ? (string) $r['par'] : '' ),
					array( 'name' => __( 'Réponse', 'notice-archeomed' ), 'value' => isset( $r['reponse'] ) ? (string) $r['reponse'] : '' ),
					array( 'name' => __( 'Le', 'notice-archeomed' ), 'value' => isset( $r['le'] ) ? (string) $r['le'] : '' ),
				),
			);
		}
		return $lignes;
	}

	/**
	 * Les messages écrits aux auteurs d'une notice, tels que le journal les
	 * garde : { message, par, par_id, le }, dans l'ordre où ils sont partis.
	 */
	private static function messages_au_journal( $id ) {
		$messages = array();
		foreach ( Notice_Archeomed_Relecture::journal_de( $id ) as $ligne ) {
			if ( 'demande_responsable' !== $ligne['geste'] ) {
				continue;
			}
			$quoi       = (array) $ligne['quoi'];
			$messages[] = array(
				'message' => isset( $quoi[0] ) ? (string) $quoi[0] : '',
				'par'     => (string) $ligne['par'],
				'par_id'  => (int) $ligne['par_id'],
				'le'      => (string) $ligne['le'],
			);
		}
		return $messages;
	}

	/**
	 * Ce qu'a écrit aux auteurs le coordinateur qui a un compte à cette
	 * adresse, et les réponses qu'il en a reçues. Son nom est au journal
	 * de chaque notice qu'il a relue ; ses messages, qu'il a rédigés, sont
	 * de lui, et sortent avec ses données.
	 */
	private function messages_du_coordinateur( $courriel ) {
		global $wpdb;
		$compte = get_user_by( 'email', trim( (string) $courriel ) );
		if ( ! $compte ) {
			return array();
		}
		$uid = (int) $compte->ID;
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id"
			. " WHERE p.post_type = %s AND ( ( pm.meta_key = '_na_relecture_journal' AND pm.meta_value LIKE %s ) OR pm.meta_key = %s )"
			. ' ORDER BY pm.post_id ASC',
			Notice_Archeomed_File::CPT, '%' . $wpdb->esc_like( 'demande_responsable' ) . '%', Notice_Archeomed_Demande::META_REPONSE ) );
		$lignes = array();
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			foreach ( self::messages_au_journal( $id ) as $n => $m ) {
				if ( $m['par_id'] !== $uid ) {
					continue;
				}
				$lignes[] = array(
					'group_id'    => 'na_messages',
					'group_label' => __( 'Messages écrits aux auteurs', 'notice-archeomed' ),
					'item_id'     => 'na-message-ecrit-' . $id . '-' . (int) $n,
					'data'        => array(
						array( 'name' => __( 'Notice', 'notice-archeomed' ), 'value' => get_the_title( $id ) ),
						array( 'name' => __( 'Message', 'notice-archeomed' ), 'value' => $m['message'] ),
						array( 'name' => __( 'Le', 'notice-archeomed' ), 'value' => $m['le'] ),
					),
				);
			}
			foreach ( (array) get_post_meta( $id, Notice_Archeomed_Demande::META_REPONSE, false ) as $n => $r ) {
				if ( ! is_array( $r ) || ! isset( $r['coordinateur_id'] ) || (int) $r['coordinateur_id'] !== $uid ) {
					continue;
				}
				$lignes[] = array(
					'group_id'    => 'na_messages',
					'group_label' => __( 'Messages écrits aux auteurs', 'notice-archeomed' ),
					'item_id'     => 'na-reponse-recue-' . $id . '-' . (int) $n,
					'data'        => array(
						array( 'name' => __( 'Notice', 'notice-archeomed' ), 'value' => get_the_title( $id ) ),
						array( 'name' => __( 'Votre message', 'notice-archeomed' ), 'value' => isset( $r['message'] ) ? (string) $r['message'] : '' ),
						array( 'name' => __( 'Réponse de', 'notice-archeomed' ), 'value' => isset( $r['par'] ) ? (string) $r['par'] : '' ),
						array( 'name' => __( 'Réponse', 'notice-archeomed' ), 'value' => isset( $r['reponse'] ) ? (string) $r['reponse'] : '' ),
						array( 'name' => __( 'Le', 'notice-archeomed' ), 'value' => isset( $r['le'] ) ? (string) $r['le'] : '' ),
					),
				);
			}
		}
		return $lignes;
	}

	/**
	 * Aucune notice n'est effacée par l'outil de WordPress : on le dit, avec
	 * ce qu'il reste à faire à la rédaction. Les échanges avec la
	 * coordination font partie de la notice, et restent avec elle.
	 */
	public function effacer( $courriel, $page = 1 ) {
		list( $trouvees, $fini ) = $this->notices_de( $courriel, $page );
		$messages = array();
		// La ligne gardée par l'annuaire d'une notice partie n'est pas une
		// archive éditoriale : elle s'efface.
		$retiree = 1 === max( 1, (int) $page ) && Notice_Archeomed_Annuaire::oublier_la_gardee( $courriel );
		if ( $retiree ) {
			$messages[] = __( 'La ligne que l’annuaire des auteurs gardait des notices purgées ou supprimées est effacée.', 'notice-archeomed' );
		}
		if ( ! empty( $trouvees ) ) {
			$messages[] = sprintf(
				/* translators: %d : nombre de notices */
				_n( '%d notice porte cette adresse. Les notices sont des archives éditoriales : elles ne sont pas effacées par cet outil. La rédaction décide de leur anonymisation ou de leur suppression, depuis la liste des notices. Une notice supprimée laisse ses auteurs dans l’annuaire : l’adresse s’en ôte ensuite par « Retirer », puis « Supprimer définitivement ». Les messages de la coordination et les réponses des auteurs sont gardés avec la notice.',
					'%d notices portent cette adresse. Les notices sont des archives éditoriales : elles ne sont pas effacées par cet outil. La rédaction décide de leur anonymisation ou de leur suppression, depuis la liste des notices. Une notice supprimée laisse ses auteurs dans l’annuaire : l’adresse s’en ôte ensuite par « Retirer », puis « Supprimer définitivement ». Les messages de la coordination et les réponses des auteurs sont gardés avec les notices.',
					count( $trouvees ), 'notice-archeomed' ),
				count( $trouvees ) );
		}
		return array(
			'items_removed'  => $retiree,
			'items_retained' => ! empty( $trouvees ),
			'messages'       => $messages,
			'done'           => $fini,
		);
	}

	/**
	 * Les fichiers des notices partent-ils sur un espace de stockage relié
	 * au site ? Déclaré dans wp-config.php, ou relié depuis les réglages.
	 */
	public static function stockage_relie() {
		if ( ! class_exists( 'Notice_Archeomed_Sdrive' ) ) {
			return false;
		}
		$lien = Notice_Archeomed_Sdrive::liaison();
		return Notice_Archeomed_Sdrive::par_constantes() || ! empty( $lien['compte'] );
	}

	/**
	 * Le texte proposé à la page de politique de confidentialité du site. Il
	 * décrit ce que l'extension fait, non ce que la revue décide : le
	 * responsable de traitement, la durée de conservation et la base légale
	 * restent à écrire par elle.
	 */
	public function proposer_le_texte() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$texte  = '<h3>' . esc_html__( 'Dépôt des notices d’archéologie médiévale', 'notice-archeomed' ) . '</h3>';
		$texte .= '<p>' . esc_html__( 'Le formulaire de dépôt recueille le nom, le prénom, l’institution et l’adresse de courriel du responsable d’opération, du co-responsable et du co-auteur, le nom, le prénom et l’adresse de courriel de qui dépose pour le responsable s’il les donne, le texte de la notice, ses illustrations et les autorisations de reproduction jointes.', 'notice-archeomed' ) . '</p>';
		$texte .= '<p>' . esc_html__( 'Ces informations sont conservées sur ce site et adressées par courriel à la rédaction de la revue ; une copie est envoyée aux personnes citées. Elles servent à l’instruction éditoriale des notices.', 'notice-archeomed' ) . '</p>';
		// Les fichiers ne restent plus sur le site : ils partent sur l'espace
		// de stockage relié, où la suppression d'une notice ne les atteint
		// pas. Le texte disait « conservés sur ce site », et c'était faux
		// dès le premier rangement. Aucune durée n'est fixée par l'extension.
		if ( self::stockage_relie() ) {
			$texte .= '<p>' . esc_html__( 'Une fois la notice adressée à la rédaction, ses fichiers — le document Word, les illustrations telles qu’elles ont été envoyées et les autorisations de reproduction — sont rangés sur l’espace de stockage en ligne relié au site ; le site n’en garde que des aperçus réduits. Supprimer une notice du site n’efface pas ces fichiers : leur durée de conservation relève de la rédaction, qui les supprime elle-même de cet espace.', 'notice-archeomed' ) . '</p>';
		}
		$texte .= '<p>' . esc_html__( 'Pendant la saisie, un brouillon est gardé dans le navigateur, sur l’appareil de l’auteur, trente jours au plus ; il est effacé après l’envoi.', 'notice-archeomed' ) . '</p>';
		$texte .= '<p>' . esc_html__( 'La recherche des lieux et des mots-clés interroge directement, depuis le navigateur, le service Pactols du réseau Frantiq ; l’adresse IP du visiteur lui est donc transmise. Selon la protection choisie, le service Turnstile de Cloudflare vérifie qu’un visiteur n’est pas un robot.', 'notice-archeomed' ) . '</p>';
		if ( Notice_Archeomed_Geocodage::actif() ) {
			$texte .= '<p>' . esc_html__( 'Quand la commune est écrite, le champ du lieu-dit propose des voies et des lieux nommés : le navigateur envoie alors à la Géoplateforme de l’Institut national de l’information géographique et forestière (IGN) le nom de la commune et le lieu-dit en cours de frappe, avec l’adresse IP du visiteur.', 'notice-archeomed' ) . '</p>';
		}
		$texte .= '<p><em>' . esc_html__( 'À compléter par la revue : le responsable du traitement, la base légale, la durée de conservation des notices et la manière d’exercer ses droits.', 'notice-archeomed' ) . '</em></p>';
		wp_add_privacy_policy_content( __( 'Formulaire des notices d’archéologie médiévale', 'notice-archeomed' ), wp_kses_post( wpautop( $texte, false ) ) );
	}
}
