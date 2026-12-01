<?php
/**
 * Écrire au responsable d'opération, depuis la relecture.
 *
 * Le coordinateur d'une rubrique, ou la direction, bute sur une question
 * que seul le responsable peut trancher : une figure à remplacer, une date
 * à vérifier sur le terrain. Il lui écrit d'ici. Le responsable reçoit le
 * message et un lien qui rouvre le formulaire de sa notice, rempli, même la
 * campagne close ; il corrige, répond s'il le veut, valide. La notice
 * revient alors au coordinateur, « corrigée par le responsable ».
 *
 * Pendant l'attente, la notice se lit sans se corriger : deux mains sur le
 * même texte, l'une sur le site, l'autre dans la relecture, se seraient
 * renvoyées au conflit. Une seule demande est ouverte à la fois, prise par
 * une écriture conditionnelle de l'état ; le lien meurt dès qu'elle se
 * ferme — correction validée, annulation, ou échéance d'un mois.
 *
 * L'adresse du responsable ne passe ni par l'écran du coordinateur ni par
 * une URL : il le choisit par son nom, et l'adresse est lue dans la notice
 * au moment où le courriel part. Les courriels partent par une file, hors de
 * la requête : un serveur de courriel lent ne retient pas le processus qui
 * a pris la demande, et une demande ne se perd pas parce qu'un envoi échoue.
 *
 * @package notice-archeomed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notice_Archeomed_Demande {

	/**
	 * La demande ouverte : { par_id, par, rubrique, pour, nom, message, le,
	 * etat_avant, version, echeance }. Elle s'efface à sa fermeture ; le
	 * journal en garde la trace.
	 */
	const META_DEMANDE = '_na_relecture_demande';

	/** L'empreinte du jeton du lien : le jeton lui-même n'est gardé nulle part ici. */
	const META_EMPREINTE = '_na_relecture_demande_empreinte';

	/**
	 * Les réponses du responsable, une ligne par correction validée : { le,
	 * par, reponse, message, coordinateur, coordinateur_id, version }.
	 */
	const META_REPONSE = '_na_relecture_reponse';

	/**
	 * Les courriels qui attendent de partir, une ligne chacun : { sorte,
	 * pour, vers_id, empreinte, objet, corps, essais, apres }. Aucune adresse
	 * n'y est écrite : elle se lit au départ, dans la notice ou le compte.
	 */
	const META_COURRIEL = '_na_relecture_courriel';

	/** Ceux à qui l'on peut écrire, par le préfixe de leurs champs. */
	const POUR = array(
		'resp'     => 'Responsable d’opération',
		'coresp'   => 'Co-responsable',
		'coauteur' => 'Co-auteur',
	);

	/** La longueur d'un message ou d'une réponse. */
	const LONGUEUR = 2000;

	/** Combien de temps le lien vaut. */
	const DUREE = MONTH_IN_SECONDS;

	/** La tâche qui fait partir les courriels. */
	const HOOK = 'na_courriels_de_relecture';

	/** Une seule tâche envoie à la fois. */
	const VERROU = 'na_relecture_verrou_courriels';

	/** Les passages qu'un courriel peut manquer avant qu'on le laisse. */
	const ESSAIS = 8;

	/** Les états d'où l'on écrit au responsable. */
	const ETATS_DE_DEPART = array( 'a_relire', 'relue', 'corrigee' );

	public function __construct() {
		add_action( 'admin_post_na_relecture_demande', array( $this, 'recevoir_la_demande' ) );
		add_action( 'admin_post_na_relecture_annuler', array( $this, 'recevoir_l_annulation' ) );
		add_action( self::HOOK, array( __CLASS__, 'en_tache' ), 10, 0 );
		// Au passage de la relance, après le dépôt des Word de relecture.
		add_action( Notice_Archeomed_File::HOOK_RELANCE, array( __CLASS__, 'reveiller' ), 23, 0 );
	}

	// ── Ce que la notice porte ─────────────────────────────────────────────

	/** La demande ouverte sur une notice, ou null. */
	public static function demande_de( $id ) {
		wp_cache_delete( (int) $id, 'post_meta' );
		$demande = get_post_meta( (int) $id, self::META_DEMANDE, true );
		if ( ! is_array( $demande ) || empty( $demande['le'] ) ) {
			return null;
		}
		return array_merge( array(
			'par_id' => 0, 'par' => '', 'rubrique' => '', 'pour' => 'resp', 'nom' => '', 'message' => '',
			'le' => '', 'etat_avant' => 'a_relire', 'version' => 0, 'echeance' => 0,
		), $demande );
	}

	/** La dernière réponse du responsable, ou null. */
	public static function derniere_reponse( $id ) {
		$lignes = (array) get_post_meta( (int) $id, self::META_REPONSE, false );
		$ligne  = end( $lignes );
		return is_array( $ligne ) && ! empty( $ligne['le'] ) ? $ligne : null;
	}

	/**
	 * Ceux à qui l'on peut écrire : les auteurs de la notice qui ont laissé
	 * une adresse, par leur nom. L'adresse ne sort pas d'ici.
	 */
	public static function destinataires( $id ) {
		$d    = get_post_meta( (int) $id, '_na_donnees', true );
		$noms = array();
		if ( ! is_array( $d ) ) {
			return $noms;
		}
		foreach ( self::POUR as $pour => $role ) {
			if ( '' === self::adresse_de( $d, $pour ) ) {
				continue;
			}
			$nom = trim( self::champ( $d, $pour . '_prenom' ) . ' ' . self::champ( $d, $pour . '_nom' ) );
			$noms[ $pour ] = array( 'nom' => '' !== $nom ? $nom : $role, 'role' => $role );
		}
		return $noms;
	}

	private static function champ( $d, $cle ) {
		return isset( $d[ $cle ] ) && is_scalar( $d[ $cle ] ) ? trim( (string) $d[ $cle ] ) : '';
	}

	private static function adresse_de( $d, $pour ) {
		$adresse = is_array( $d ) && isset( self::POUR[ $pour ] ) ? self::champ( $d, $pour . '_email' ) : '';
		return '' !== $adresse && is_email( $adresse ) ? $adresse : '';
	}

	/** L'écriture conditionnelle de l'état, celle de la relecture. */
	private static function changer_l_etat( $id, $avant, $apres ) {
		return Notice_Archeomed_Relecture::changer_l_etat( $id, $avant, $apres );
	}

	/** Le libellé d'un état, pour une ligne du journal. */
	private static function libelle( $etat ) {
		return isset( Notice_Archeomed_Relecture::ETATS[ $etat ] ) ? Notice_Archeomed_Relecture::ETATS[ $etat ] : (string) $etat;
	}

	// ── La demande ─────────────────────────────────────────────────────────

	/**
	 * Écrit au responsable d'opération : la notice passe « en attente du
	 * responsable », le lien naît, le courriel entre dans la file. Rend une
	 * chaîne vide, ou ce qui l'a empêché.
	 *
	 * L'état change le premier, par une écriture conditionnelle : de deux
	 * coordinateurs qui écrivent au même instant, un seul ouvre la demande,
	 * et l'autre apprend qu'elle l'est déjà.
	 *
	 * Et sous le verrou de la notice, celui que prend tout enregistrement de
	 * la relecture : sans lui, la direction qui enregistrait au même instant
	 * avait lu « à relire », écrivait sa saisie et son état par-dessus la
	 * demande, et le responsable corrigeait une notice qu'on venait de
	 * changer. Tenue par un autre, la notice attend qu'il l'ait rendue.
	 */
	public static function envoyer( $id, $pour, $message, $utilisateur = null ) {
		$id     = (int) $id;
		$compte = Notice_Archeomed_Relecture::compte( $utilisateur );
		$plugin = Notice_Archeomed_Relecture::plugin();
		if ( $compte instanceof Notice_Archeomed_Regard ) {
			return 'vue comme un coordinateur, la relecture n’envoie rien';
		}
		$droit = Notice_Archeomed_Relecture::droit_sur( $id, $compte );
		if ( null === $droit || null === $plugin ) {
			return 'cette notice n’est pas de vos rubriques';
		}
		if ( 'renvoi' === $droit['sorte'] ) {
			return 'seul le coordinateur de la rubrique de la notice, ou la direction, écrit à son responsable';
		}
		$etat = Notice_Archeomed_Relecture::etat_de( $id );
		if ( 'demande' === $etat ) {
			return 'une demande est déjà ouverte pour cette notice';
		}
		if ( 'validee' === $etat ) {
			return 'la notice est validée : elle ne se corrige plus, pas même par son responsable';
		}
		if ( ! in_array( $etat, self::ETATS_DE_DEPART, true ) ) {
			return 'la notice n’est pas dans un état où l’on écrit à son responsable';
		}
		$message = trim( (string) $message );
		if ( '' === $message ) {
			return 'le message est vide';
		}
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $message ) : strlen( $message ) ) > self::LONGUEUR ) {
			return sprintf( 'le message dépasse %d caractères', self::LONGUEUR );
		}
		$noms = self::destinataires( $id );
		if ( ! isset( $noms[ $pour ] ) ) {
			return 'ce destinataire n’a pas laissé d’adresse dans la notice';
		}
		$verrou = Notice_Archeomed_Relecture::prendre_le_verrou( $id, $compte->ID );
		if ( ! $verrou['tenu'] ) {
			$tenant = get_userdata( $verrou['par'] );
			return sprintf( 'la notice est ouverte par %s : écrivez au responsable quand elle l’aura rendue',
				$tenant ? $tenant->display_name : 'quelqu’un d’autre' );
		}
		$jeton     = strtolower( wp_generate_password( 40, false, false ) );
		$empreinte = hash( 'sha256', $jeton );
		$lien      = $plugin->lien_de_la_demande( $id, $jeton, $empreinte );
		if ( '' === $lien ) {
			Notice_Archeomed_Relecture::liberer_le_verrou( $id, $compte->ID );
			return 'aucune page publiée ne porte le formulaire de dépôt';
		}
		if ( ! self::changer_l_etat( $id, $etat, 'demande' ) ) {
			delete_transient( 'na_reprise_' . $jeton );
			Notice_Archeomed_Relecture::liberer_le_verrou( $id, $compte->ID );
			return 'la notice a changé entre-temps : rechargez-la';
		}
		$echeance = time() + self::DUREE;
		update_post_meta( $id, self::META_DEMANDE, wp_slash( array(
			'par_id'     => (int) $compte->ID,
			'par'        => (string) $compte->display_name,
			'rubrique'   => (string) $droit['rubrique'],
			'pour'       => (string) $pour,
			'nom'        => (string) $noms[ $pour ]['nom'],
			'message'    => $message,
			'le'         => current_time( 'mysql' ),
			'etat_avant' => $etat,
			'version'    => max( 1, (int) get_post_meta( $id, '_na_version', true ) ),
			'echeance'   => $echeance,
		) ) );
		update_post_meta( $id, self::META_EMPREINTE, $empreinte );
		Notice_Archeomed_Relecture::noter_au_journal( $id, $compte, array(
			sprintf( 'message à %s (%s) : %s', $noms[ $pour ]['nom'], $noms[ $pour ]['role'], $message ),
			'état : ' . self::libelle( $etat ) . ' → ' . self::libelle( 'demande' ),
		), $etat, 'demande', '', 0, 'demande_responsable' );
		Notice_Archeomed_Relecture::liberer_le_verrou( $id, $compte->ID );

		$d      = get_post_meta( $id, '_na_donnees', true );
		$titre  = $plugin->titre_de_liste( is_array( $d ) ? $d : array() );
		$corps  = '<p>Bonjour,</p>'
			. '<p>' . esc_html( (string) $compte->display_name ) . ', qui coordonne la rubrique « ' . esc_html( $plugin->titre_de_rubrique( $droit['rubrique'] ) )
			. ' » de la Chronique d’<em>Archéologie médiévale</em>, relit votre notice <strong>' . esc_html( $titre ) . '</strong> et vous écrit&nbsp;:</p>'
			. '<blockquote style="margin:1em 0;padding:.5em 1em;border-left:3px solid #ccc">' . nl2br( esc_html( $message ) ) . '</blockquote>'
			. '<p>Ce lien rouvre le formulaire de votre notice, rempli&nbsp;: vous pouvez en corriger le texte et les illustrations, et répondre au coordinateur. '
			. 'Il vaut jusqu’au ' . esc_html( Notice_Archeomed_File::jour_lisible( $echeance ) ) . ', et pour une seule correction.<br>'
			. '<a href="' . esc_url( $lien ) . '">' . esc_html( $lien ) . '</a></p>'
			. '<p>Quand vous aurez validé votre correction, la coordination en sera avertie.</p>'
			. '<p>La rédaction</p>';
		self::mettre_en_file( $id, array(
			'sorte'     => 'demande',
			'pour'      => (string) $pour,
			'empreinte' => $empreinte,
			'objet'     => $plugin->lieu_en_capitales( is_array( $d ) ? $d : array() ) . ' — correction demandée pour votre notice - Archéologie médiévale',
			'corps'     => $corps,
		) );
		return '';
	}

	/**
	 * Le lien d'une demande vaut-il encore ? Il faut que la notice attende
	 * toujours son responsable, et que l'empreinte soit celle de la demande
	 * ouverte : annulée, échue ou close par la correction, elle n'en a plus.
	 * Une demande échue s'annule ici même, à la première lecture.
	 */
	public static function garde_valable( $id, $empreinte ) {
		$id        = (int) $id;
		$empreinte = (string) $empreinte;
		if ( ! $id || '' === $empreinte ) {
			return false;
		}
		self::echoir_si_due( $id );
		if ( 'demande' !== Notice_Archeomed_Relecture::etat_de( $id ) ) {
			return false;
		}
		$tenue = (string) get_post_meta( $id, self::META_EMPREINTE, true );
		return '' !== $tenue && hash_equals( $tenue, $empreinte );
	}

	/** Annule la demande d'une notice si son mois est passé. */
	public static function echoir_si_due( $id ) {
		$demande = self::demande_de( $id );
		if ( null !== $demande && (int) $demande['echeance'] > 0 && (int) $demande['echeance'] < time()
			&& 'demande' === Notice_Archeomed_Relecture::etat_de( $id ) ) {
			self::annuler( $id, 0, true );
		}
	}

	/**
	 * Ferme la demande sans correction : la notice reprend l'état d'avant,
	 * le lien meurt. Son auteur ou la direction l'annule ; l'échéance aussi,
	 * sans compte. Rend une chaîne vide, ou ce qui l'a empêché.
	 */
	public static function annuler( $id, $utilisateur = null, $echue = false ) {
		$id      = (int) $id;
		$demande = self::demande_de( $id );
		$compte  = null;
		if ( ! $echue ) {
			$compte = Notice_Archeomed_Relecture::compte( $utilisateur );
			if ( $compte instanceof Notice_Archeomed_Regard ) {
				return 'vue comme un coordinateur, la relecture n’enregistre rien';
			}
			if ( null === Notice_Archeomed_Relecture::droit_sur( $id, $compte ) ) {
				return 'cette notice n’est pas de vos rubriques';
			}
			if ( ! Notice_Archeomed_Relecture::peut_tout( $compte ) && ( null === $demande || (int) $demande['par_id'] !== (int) $compte->ID ) ) {
				return 'seul qui a écrit au responsable, ou la direction, annule la demande';
			}
		}
		if ( 'demande' !== Notice_Archeomed_Relecture::etat_de( $id ) ) {
			return 'aucune demande n’est ouverte pour cette notice';
		}
		$avant = null !== $demande && in_array( $demande['etat_avant'], self::ETATS_DE_DEPART, true ) ? $demande['etat_avant'] : 'a_relire';
		if ( ! self::changer_l_etat( $id, 'demande', $avant ) ) {
			return 'la demande vient d’être close';
		}
		delete_post_meta( $id, self::META_EMPREINTE );
		delete_post_meta( $id, self::META_DEMANDE );
		$qui  = null !== $demande ? ' à ' . $demande['nom'] : '';
		$quoi = array(
			$echue ? 'demande' . $qui . ' échue, un mois passé sans correction' : 'demande' . $qui . ' annulée',
			'état : ' . self::libelle( 'demande' ) . ' → ' . self::libelle( $avant ),
		);
		if ( $echue ) {
			// Personne n'a fermé la demande : le temps l'a fait, et la ligne
			// le dit plutôt que de rester sans auteur.
			Notice_Archeomed_Relecture::noter_sans_compte( $id, 'échéance de la demande', '', $quoi, 'demande', $avant, 'demande_echue' );
		} else {
			Notice_Archeomed_Relecture::noter_au_journal( $id, $compte, $quoi, 'demande', $avant, '', 0, 'demande_annulee' );
		}
		return '';
	}

	/**
	 * Le responsable a validé sa correction : la demande se ferme, la
	 * notice revient au coordinateur, « corrigée par le responsable », et
	 * celui-ci en est averti. Appelé après que la correction est écrite :
	 * rien d'ici ne la défait.
	 *
	 * Si la demande a été annulée entre l'ouverture du formulaire et son
	 * envoi, la correction est tout de même là : la notice passe aussi
	 * « corrigée », pour qu'on la relise.
	 */
	public static function conclure( $id, $version, $champs, $reponse ) {
		$id      = (int) $id;
		$demande = self::demande_de( $id );
		$avant   = 'demande';
		if ( ! self::changer_l_etat( $id, 'demande', 'corrigee' ) ) {
			$avant = Notice_Archeomed_Relecture::etat_de( $id );
			if ( in_array( $avant, array( 'a_relire', 'relue' ), true ) ) {
				self::changer_l_etat( $id, $avant, 'corrigee' );
			}
		}
		$etat = Notice_Archeomed_Relecture::etat_de( $id );
		delete_post_meta( $id, self::META_EMPREINTE );
		delete_post_meta( $id, self::META_DEMANDE );
		$nom     = null !== $demande && '' !== $demande['nom'] ? $demande['nom'] : 'le responsable d’opération';
		$reponse = trim( (string) $reponse );
		$quoi    = array( 'corrigée par ' . $nom . ( ! empty( $champs ) ? ' : ' . implode( ', ', array_map( 'strval', (array) $champs ) ) : '' ) );
		if ( '' !== $reponse ) {
			$quoi[] = 'réponse : ' . $reponse;
		}
		if ( $etat !== $avant ) {
			$quoi[] = 'état : ' . self::libelle( $avant ) . ' → ' . self::libelle( $etat );
		}
		// Le responsable n'a pas de compte : sa ligne s'écrit à son nom.
		Notice_Archeomed_Relecture::noter_sans_compte( $id, $nom, 'responsable', $quoi, $avant, $etat, 'correction_responsable', (int) $version );
		// Un renvoi qu'il a retiré, ou porté ailleurs, perd sa marque : la
		// ligne vient après la sienne, et porte son nom.
		Notice_Archeomed_Relecture::oublier_les_renvois_partis( $id, array( 'par' => $nom, 'role' => 'responsable' ) );
		add_post_meta( $id, self::META_REPONSE, wp_slash( array(
			'le'              => current_time( 'mysql' ),
			'par'             => $nom,
			'reponse'         => $reponse,
			'message'         => null !== $demande ? $demande['message'] : '',
			'coordinateur'    => null !== $demande ? $demande['par'] : '',
			'coordinateur_id' => null !== $demande ? (int) $demande['par_id'] : 0,
			'version'         => (int) $version,
		) ) );
		try {
			Notice_Archeomed_Relecture::inscrire_au_depot( $id, (int) $version );
			Notice_Archeomed_Rangement::programmer( $id );
		} catch ( Throwable $e ) {
			error_log( 'Notice Archeomed: dépôt du Word de la correction du responsable non inscrit pour la notice ' . $id . ' (' . $e->getMessage() . ').' );
		}
		$plugin = Notice_Archeomed_Relecture::plugin();
		if ( null === $demande || ! $demande['par_id'] || null === $plugin ) {
			return;
		}
		$d     = get_post_meta( $id, '_na_donnees', true );
		$titre = $plugin->titre_de_liste( is_array( $d ) ? $d : array() );
		$lien  = self::lien_vers_la_notice( (int) $demande['par_id'], $demande['rubrique'], $id );
		$corps = '<p>Bonjour,</p>'
			. '<p>' . esc_html( $nom ) . ' a corrigé la notice <strong>' . esc_html( $titre ) . '</strong> (' . esc_html( $plugin->titre_de_rubrique( $demande['rubrique'] ) ) . ').</p>'
			. '<p>Votre message du ' . esc_html( Notice_Archeomed_File::date_lisible( $demande['le'], true ) ) . '&nbsp;:</p>'
			. '<blockquote style="margin:1em 0;padding:.5em 1em;border-left:3px solid #ccc">' . nl2br( esc_html( $demande['message'] ) ) . '</blockquote>'
			. ( '' !== $reponse
				? '<p>Sa réponse&nbsp;:</p><blockquote style="margin:1em 0;padding:.5em 1em;border-left:3px solid #ccc">' . nl2br( esc_html( $reponse ) ) . '</blockquote>'
				: '<p>Pas de réponse écrite.</p>' )
			. ( ! empty( $champs ) ? '<p>Ce qui a changé&nbsp;: ' . esc_html( implode( ', ', array_map( 'strval', (array) $champs ) ) ) . '.</p>' : '' )
			. '<p>La notice vous attend dans la relecture, « ' . esc_html( self::libelle( 'corrigee' ) ) . ' »&nbsp;:<br>'
			. '<a href="' . esc_url( $lien ) . '">' . esc_html( $lien ) . '</a></p>';
		self::mettre_en_file( $id, array(
			'sorte'   => 'reponse',
			'vers_id' => (int) $demande['par_id'],
			'objet'   => $plugin->lieu_en_capitales( is_array( $d ) ? $d : array() ) . ' — corrigée par le responsable d’opération',
			'corps'   => $corps,
		) );
	}

	/**
	 * L'adresse de la notice dans la relecture, pour le courriel qui
	 * prévient le coordinateur. Qui relit par son lien personnel, sans mot
	 * de passe, ne passerait pas la connexion du site : il reçoit son lien,
	 * qui ouvre sa session et mène à la notice. Le courriel va à l'adresse
	 * de son compte, comme celui qui lui a donné ce lien. Révoqué ensuite,
	 * le lien dit qu'il n'est plus valable, comme tout lien révoqué. Un
	 * compte à mot de passe, ou la direction, reçoit l'adresse simple.
	 */
	private static function lien_vers_la_notice( $compte_id, $rubrique, $id ) {
		$simple = Notice_Archeomed_Relecture::url( $rubrique, $id );
		$compte = get_userdata( (int) $compte_id );
		$perso  = ( $compte instanceof WP_User ) && Notice_Archeomed_Relecture::lien_permis( $compte )
			? Notice_Archeomed_Relecture::lien_de( $compte->ID ) : '';
		if ( '' === $perso ) {
			return $simple;
		}
		$args  = array();
		$query = (string) wp_parse_url( $simple, PHP_URL_QUERY );
		wp_parse_str( $query, $args );
		return add_query_arg( array_intersect_key( $args, array( 'na_rubrique' => 1, 'na_notice' => 1 ) ), $perso );
	}

	// ── Les courriels, par la file ─────────────────────────────────────────

	/** Met un courriel dans la file de la notice, et la tâche en route. */
	private static function mettre_en_file( $id, $ligne ) {
		add_post_meta( (int) $id, self::META_COURRIEL, wp_slash( array_merge( array(
			'sorte' => '', 'pour' => '', 'vers_id' => 0, 'empreinte' => '', 'objet' => '', 'corps' => '',
			'essais' => 0, 'apres' => time(),
		), $ligne ) ) );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/** Les lignes de la file d'une notice, avec leur identifiant de métadonnée. */
	private static function lignes_de( $id ) {
		global $wpdb;
		$lignes = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id",
			(int) $id, self::META_COURRIEL ) ) as $brute ) {
			$lignes[ (int) $brute->meta_id ] = maybe_unserialize( $brute->meta_value );
		}
		return $lignes;
	}

	/** Les notices dont un courriel attend. */
	private static function notices_en_file() {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id LIMIT 50", self::META_COURRIEL ) ) );
	}

	/** Combien de courriels de relecture attendent de partir. */
	public static function en_attente() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META_COURRIEL ) );
	}

	/**
	 * L'adresse d'un courriel de la file, lue au moment où il part ; vide
	 * s'il ne doit plus partir. Le courriel d'une demande annulée ou échue
	 * avant son départ ne part pas : son lien ne vaudrait plus rien.
	 */
	private static function adresse_du_courriel( $id, $ligne ) {
		if ( 'demande' === $ligne['sorte'] ) {
			if ( 'demande' !== Notice_Archeomed_Relecture::etat_de( $id )
				|| ! hash_equals( (string) get_post_meta( $id, self::META_EMPREINTE, true ), (string) $ligne['empreinte'] ) ) {
				return '';
			}
			return self::adresse_de( get_post_meta( $id, '_na_donnees', true ), (string) $ligne['pour'] );
		}
		$compte = get_userdata( (int) $ligne['vers_id'] );
		return $compte && is_email( $compte->user_email ) ? (string) $compte->user_email : '';
	}

	/**
	 * Ce que le planificateur appelle : les courriels qui attendent, sur le
	 * modèle du dépôt des Word — un verrou, un budget de temps, l'attente
	 * dans les notices, et un délai qui s'allonge à chaque échec.
	 */
	public static function en_tache() {
		global $wpdb;
		$jeton = Notice_Archeomed_Rangement::prendre_le_verrou( self::VERROU );
		if ( ! $jeton ) {
			return;
		}
		$echeance = Notice_Archeomed_Rangement::echeance();
		$prochain = 0;
		try {
			foreach ( self::notices_en_file() as $id ) {
				foreach ( self::lignes_de( $id ) as $mid => $ligne ) {
					if ( microtime( true ) > $echeance - Notice_Archeomed_Rangement::MARGE ) {
						$prochain = time() + MINUTE_IN_SECONDS;
						break 2;
					}
					if ( ! is_array( $ligne ) ) {
						delete_metadata_by_mid( 'post', $mid );
						continue;
					}
					$ligne = array_merge( array( 'sorte' => '', 'pour' => '', 'vers_id' => 0, 'empreinte' => '', 'objet' => '', 'corps' => '', 'essais' => 0, 'apres' => 0 ), $ligne );
					if ( (int) $ligne['apres'] > time() ) {
						$prochain = $prochain ? min( $prochain, (int) $ligne['apres'] ) : (int) $ligne['apres'];
						continue;
					}
					$vers = self::adresse_du_courriel( $id, $ligne );
					if ( '' === $vers ) {
						delete_metadata_by_mid( 'post', $mid );
						continue;
					}
					$plugin   = Notice_Archeomed_Relecture::plugin();
					$entetes  = array( 'Content-Type: text/html; charset=UTF-8' );
					$redaction = null !== $plugin ? $plugin->adresse_de_contact() : '';
					if ( '' !== $redaction ) {
						$entetes[] = 'Reply-To: ' . $redaction;
					}
					$parti = Notice_Archeomed_Pactols::courriel( $vers, (string) $ligne['objet'],
						'<html><body><div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#222">' . $ligne['corps'] . '</div></body></html>',
						$entetes );
					if ( $parti ) {
						delete_metadata_by_mid( 'post', $mid );
						continue;
					}
					$ligne['essais'] = (int) $ligne['essais'] + 1;
					if ( $ligne['essais'] >= self::ESSAIS ) {
						delete_metadata_by_mid( 'post', $mid );
						$etat = Notice_Archeomed_Relecture::etat_de( $id );
						Notice_Archeomed_Relecture::noter_au_journal( $id, 0, array(
							'demande' === $ligne['sorte'] ? 'le courriel au responsable d’opération n’a pas pu partir' : 'le courriel au coordinateur n’a pas pu partir',
						), $etat, $etat, '', 0, 'courriel_perdu' );
						error_log( 'Notice Archeomed: courriel de relecture abandonné pour la notice ' . $id . '.' );
						continue;
					}
					$ligne['apres'] = time() + min( 6 * HOUR_IN_SECONDS, 5 * MINUTE_IN_SECONDS * ( 1 << ( $ligne['essais'] - 1 ) ) );
					$wpdb->update( $wpdb->postmeta, array( 'meta_value' => maybe_serialize( $ligne ) ), array( 'meta_id' => (int) $mid ), array( '%s' ), array( '%d' ) );
					$prochain = $prochain ? min( $prochain, (int) $ligne['apres'] ) : (int) $ligne['apres'];
				}
				wp_cache_delete( $id, 'post_meta' );
			}
		} finally {
			Notice_Archeomed_Rangement::rendre_le_verrou( $jeton, self::VERROU );
		}
		wp_clear_scheduled_hook( self::HOOK );
		if ( $prochain > 0 ) {
			wp_schedule_single_event( max( $prochain, time() + MINUTE_IN_SECONDS ), self::HOOK );
		}
	}

	/**
	 * Au passage de la relance : les demandes échues s'annulent, et la file
	 * des courriels reprend si la tâche manque.
	 */
	public static function reveiller() {
		$ouvertes = get_posts( array(
			'post_type'        => Notice_Archeomed_File::CPT,
			'post_status'      => 'any',
			'fields'           => 'ids',
			'posts_per_page'   => 50,
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'meta_key'         => '_na_relecture_etat',
			'meta_value'       => 'demande',
		) );
		foreach ( array_map( 'intval', (array) $ouvertes ) as $id ) {
			self::echoir_si_due( $id );
		}
		if ( self::en_attente() > 0 && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/** À la désactivation, la tâche s'efface ; la file reste dans les notices. */
	public static function desactiver() {
		wp_unschedule_hook( self::HOOK );
	}

	// ── Les gestes de l'écran ──────────────────────────────────────────────

	/** Le bouton « Envoyer » du bloc. */
	public function recevoir_la_demande() {
		$id = isset( $_POST['notice'] ) ? absint( $_POST['notice'] ) : 0;
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Droits insuffisants.', 'notice-archeomed' ) );
		}
		check_admin_referer( 'na_relecture_demande_' . $id );
		$vue = Notice_Archeomed_Relecture::vue();
		if ( null !== $vue ) {
			Notice_Archeomed_Relecture::refuser_pendant_la_vue( $vue, $id );
		}
		$pour    = isset( $_POST['pour'] ) && is_string( $_POST['pour'] ) ? sanitize_key( wp_unslash( $_POST['pour'] ) ) : '';
		$message = isset( $_POST['message'] ) && is_string( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$refus   = self::envoyer( $id, $pour, $message );
		Notice_Archeomed_Relecture::dire( '' === $refus ? 'success' : 'error', '' === $refus
			? 'Votre message part vers le responsable d’opération, avec le lien de sa notice. Elle reste en lecture seule jusqu’à ce que sa correction soit validée.'
			: 'Rien n’est envoyé : ' . $refus . '.' );
		self::revenir( $id );
	}

	/** Le bouton « Annuler la demande ». */
	public function recevoir_l_annulation() {
		$id = isset( $_POST['notice'] ) ? absint( $_POST['notice'] ) : 0;
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Droits insuffisants.', 'notice-archeomed' ) );
		}
		check_admin_referer( 'na_relecture_annuler_' . $id );
		$vue = Notice_Archeomed_Relecture::vue();
		if ( null !== $vue ) {
			Notice_Archeomed_Relecture::refuser_pendant_la_vue( $vue, $id );
		}
		$refus = self::annuler( $id );
		Notice_Archeomed_Relecture::dire( '' === $refus ? 'success' : 'error', '' === $refus
			? 'La demande est annulée : son lien ne vaut plus, et la notice se corrige de nouveau.'
			: 'Rien n’est changé : ' . $refus . '.' );
		self::revenir( $id );
	}

	private static function revenir( $id ) {
		wp_safe_redirect( Notice_Archeomed_Relecture::url(
			Notice_Archeomed_Relecture::rubrique_demandee( Notice_Archeomed_Relecture::rubriques_de(), $_POST ),
			null === Notice_Archeomed_Relecture::droit_sur( $id ) ? 0 : $id ) );
		exit;
	}

	// ── Le bloc de la notice ouverte ───────────────────────────────────────

	/**
	 * Ce que la notice ouverte montre de l'échange avec le responsable : sa
	 * dernière réponse, la demande en cours, ou le formulaire pour lui
	 * écrire. Vu comme un coordinateur, le bloc se dessine tel qu'il le
	 * verrait, et l'écran le rend inerte.
	 */
	public static function afficher_le_bloc( $id, $droit, $rubrique, $etat, $regard ) {
		$id     = (int) $id;
		$plugin = Notice_Archeomed_Relecture::plugin();
		if ( ! is_array( $droit ) || null === $plugin ) {
			return;
		}
		$compte = $regard ? Notice_Archeomed_Relecture::vue() : wp_get_current_user();
		$rang   = array_search( $rubrique, $plugin->rubriques(), true );
		$caches = '<input type="hidden" name="notice" value="' . $id . '"><input type="hidden" name="rubrique" value="' . esc_attr( (string) ( false !== $rang ? $rang + 1 : 0 ) ) . '">';

		$reponse = self::derniere_reponse( $id );
		if ( null !== $reponse && 'demande' !== $etat ) {
			echo '<section class="na-rel-demande" aria-labelledby="na-rel-reponse-' . $id . '"><h3 id="na-rel-reponse-' . $id . '" class="na-rel-sous-titre">'
				. esc_html( sprintf( 'Corrigée par %s, le %s', $reponse['par'], Notice_Archeomed_File::date_lisible( $reponse['le'], true ) ) ) . '</h3>';
			if ( '' !== (string) $reponse['message'] ) {
				echo '<p>' . esc_html( sprintf( 'Le message de %s :', '' !== (string) $reponse['coordinateur'] ? $reponse['coordinateur'] : 'la relecture' ) ) . '</p>'
					. '<p class="na-rel-citation">' . esc_html( $reponse['message'] ) . '</p>';
			}
			echo '' !== trim( (string) $reponse['reponse'] )
				? '<p>' . esc_html__( 'Sa réponse :', 'notice-archeomed' ) . '</p><p class="na-rel-citation">' . esc_html( $reponse['reponse'] ) . '</p>'
				: '<p>' . esc_html__( 'Pas de réponse écrite.', 'notice-archeomed' ) . '</p>';
			echo '</section>';
		}

		if ( 'demande' === $etat ) {
			$demande = self::demande_de( $id );
			echo '<div class="na-rel-demande na-rel-demande--attente"><p><strong>' . esc_html__( 'En attente du responsable d’opération.', 'notice-archeomed' ) . '</strong> ';
			if ( null !== $demande ) {
				echo esc_html( sprintf( '%s a écrit le %s à %s ; le lien vaut jusqu’au %s. La notice se lit sans se corriger jusqu’à ce que la correction soit validée.',
					$demande['par'], Notice_Archeomed_File::date_lisible( $demande['le'], true ), $demande['nom'], Notice_Archeomed_File::jour_lisible( (int) $demande['echeance'] ) ) ) . '</p>'
					. '<p class="na-rel-citation">' . esc_html( $demande['message'] ) . '</p>';
			} else {
				echo esc_html__( 'La notice se lit sans se corriger jusqu’à ce que la correction soit validée.', 'notice-archeomed' ) . '</p>';
			}
			$peut = ( $compte instanceof WP_User ) && $compte->exists()
				&& ( Notice_Archeomed_Relecture::peut_tout( $compte ) || ( null !== $demande && (int) $demande['par_id'] === (int) $compte->ID ) );
			if ( $peut ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="na-rel-form"><input type="hidden" name="action" value="na_relecture_annuler">' . $caches;
				wp_nonce_field( 'na_relecture_annuler_' . $id );
				echo '<p><button type="submit" class="na-rel-bouton">' . esc_html__( 'Annuler la demande', 'notice-archeomed' ) . '</button> '
					. '<span class="na-rel-aide">' . esc_html__( 'Le lien du responsable cessera de valoir, et la notice reprendra l’état qu’elle avait.', 'notice-archeomed' ) . '</span></p></form>';
			} elseif ( null !== $demande ) {
				echo '<p class="na-rel-aide">' . esc_html( sprintf( 'La demande ne s’annule que par %s ou par la direction.', $demande['par'] ) ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( 'renvoi' === $droit['sorte'] ) {
			return;
		}
		if ( 'validee' === $etat ) {
			echo '<p class="na-rel-aide">' . esc_html__( 'La notice est validée : on n’en demande plus la correction à son responsable. La direction la rouvre d’abord, s’il le faut.', 'notice-archeomed' ) . '</p>';
			return;
		}
		if ( ! in_array( $etat, self::ETATS_DE_DEPART, true ) ) {
			return;
		}
		$noms = self::destinataires( $id );
		echo '<details class="na-rel-demande"><summary>' . esc_html__( 'Écrire au responsable d’opération', 'notice-archeomed' ) . '</summary>';
		if ( empty( $noms ) ) {
			echo '<p>' . esc_html__( 'Aucun auteur de la notice n’a laissé d’adresse : écrivez à la rédaction, qui transmettra.', 'notice-archeomed' ) . '</p></details>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="na-rel-form"><input type="hidden" name="action" value="na_relecture_demande">' . $caches;
		wp_nonce_field( 'na_relecture_demande_' . $id );
		echo '<fieldset><legend>' . esc_html__( 'Destinataire', 'notice-archeomed' ) . '</legend>';
		$premier = isset( $noms['resp'] ) ? 'resp' : key( $noms );
		foreach ( $noms as $pour => $qui ) {
			$champ = 'na-rel-pour-' . $id . '-' . $pour;
			echo '<p><input type="radio" id="' . esc_attr( $champ ) . '" name="pour" value="' . esc_attr( $pour ) . '"' . ( $pour === $premier ? ' checked' : '' ) . '> '
				. '<label for="' . esc_attr( $champ ) . '">' . esc_html( $qui['nom'] ) . ' <span class="na-rel-aide" style="display:inline">(' . esc_html( $qui['role'] ) . ')</span></label></p>';
		}
		echo '</fieldset>';
		echo '<p class="na-rel-champ"><label for="na-rel-demande-' . $id . '">' . esc_html__( 'Votre message', 'notice-archeomed' ) . '</label>'
			. '<span class="na-rel-aide" id="na-rel-demande-aide-' . $id . '">' . esc_html__( 'Le destinataire reçoit votre message et le lien vers le formulaire de sa notice, pour la corriger. Pendant ce temps la notice reste en lecture seule ; vous verrez « Corrigée » dans le sommaire quand la correction sera validée.', 'notice-archeomed' ) . '</span>'
			. '<textarea id="na-rel-demande-' . $id . '" name="message" rows="5" maxlength="' . (int) self::LONGUEUR . '" required aria-describedby="na-rel-demande-aide-' . $id . '"></textarea></p>'
			. '<p><button type="submit" class="na-rel-bouton">' . esc_html__( 'Envoyer', 'notice-archeomed' ) . '</button></p></form></details>';
	}
}
