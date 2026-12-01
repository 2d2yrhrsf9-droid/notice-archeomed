<?php
/**
 * Le responsable d'opération corrige sa notice par le lien qu'un
 * coordinateur lui a écrit, comme de son navigateur, campagne close.
 *
 * Usage : php demande-http.php <adresse du site> <instantané>
 *
 * L'instantané est celui que demande-responsable.php a préparé : le lien,
 * le message du coordinateur, la réponse à donner, le lieu-dit d'avant.
 *
 * La page ouverte par le lien doit porter le formulaire rempli, l'encadré
 * qui cite le message et nomme le coordinateur, et le champ « Réponse au
 * coordinateur ». Le formulaire renvoyé, lieu-dit changé et réponse
 * écrite, doit mener à la page de la correction faite. Le même lien,
 * rouvert, doit se dire expiré ; le même formulaire, renvoyé, doit être
 * refusé sans rien enregistrer. Ce que la base en garde, c'est
 * demande-responsable.php qui le constate.
 *
 * À n'utiliser que sur un site d'essai, protection suspendue (NA_PROTECTION).
 */

require __DIR__ . '/formulaire.php';

$site = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : '';
$n    = isset( $argv[2] ) && is_file( $argv[2] ) ? json_decode( (string) file_get_contents( $argv[2] ), true ) : null;
if ( '' === $site || ! is_array( $n ) || empty( $n['lien'] ) ) {
	fwrite( STDERR, "Usage : php demande-http.php <adresse> <instantané>\n" );
	exit( 2 );
}

/** Une requête, sans suivre la redirection : { code, lieu, corps }. */
function requete( $url, $champs = null ) {
	$c = curl_init( $url );
	curl_setopt_array( $c, array(
		CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 120,
	) );
	if ( null !== $champs ) {
		curl_setopt_array( $c, array( CURLOPT_POST => true, CURLOPT_POSTFIELDS => $champs ) );
	}
	$brut  = (string) curl_exec( $c );
	$code  = (int) curl_getinfo( $c, CURLINFO_HTTP_CODE );
	$taille = (int) curl_getinfo( $c, CURLINFO_HEADER_SIZE );
	curl_close( $c );
	$tete = substr( $brut, 0, $taille );
	return array(
		'code'  => $code,
		'lieu'  => preg_match( '/^Location:\s*(.+)$/mi', $tete, $m ) ? trim( $m[1] ) : '',
		'corps' => substr( $brut, $taille ),
	);
}

/** Le texte d'un nœud, espaces insécables ramenés à l'espace simple. */
function texte_de( $xp, $chemin ) {
	$noeuds = $xp->query( $chemin );
	if ( ! $noeuds || 0 === $noeuds->length ) {
		return null;
	}
	return trim( preg_replace( '/[\s\x{00A0}\x{202F}]+/u', ' ', $noeuds->item( 0 )->textContent ) );
}

$echecs = array();

// La page ouverte par le lien du courriel.
$page = requete( $n['lien'] );
$dom  = new DOMDocument();
@$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $page['corps'] );
$xp      = new DOMXPath( $dom );
$champs  = champs_du_formulaire( $page['corps'] );
$cite    = texte_de( $xp, '//blockquote[contains(concat(" ", normalize-space(@class), " "), " na-demande-message ")]' );
$encadre = texte_de( $xp, '//div[@id="na-demande"]' );
$etiquette = texte_de( $xp, '//form[@id="na-form"]//label[@for="na-reponse-coordinateur"]' );
if ( 200 !== $page['code'] || false === strpos( $page['corps'], 'id="na-form"' ) ) {
	echo '::error::le lien de la demande ne rouvre pas le formulaire (', $page['code'], ")\n";
	exit( 1 );
}
if ( $n['message'] !== $cite ) {
	$echecs[] = 'l’encadré ne cite pas le message du coordinateur : ' . var_export( $cite, true );
}
if ( null === $encadre || false === strpos( $encadre, 'Paul Durand' ) || false === strpos( $encadre, 'Ce lien ne sert qu’une fois' ) ) {
	$echecs[] = 'l’encadré ne nomme pas le coordinateur ou ne dit pas que le lien ne sert qu’une fois : ' . var_export( $encadre, true );
}
if ( null === $etiquette || 0 !== strpos( $etiquette, 'Réponse au coordinateur' ) || ! array_key_exists( 'reponse_au_coordinateur', $champs )
	|| ! isset( $champs['demande_ouverte'] ) || '1' !== $champs['demande_ouverte'] ) {
	$echecs[] = 'le champ « Réponse au coordinateur » manque au formulaire : ' . var_export( $etiquette, true );
}
foreach ( array( 'reprise_jeton', 'corrige_version', 'notice_archeomed_nonce', 'na_ts', 'lieu_dit', 'texte_notice' ) as $attendu ) {
	if ( ! isset( $champs[ $attendu ] ) || '' === $champs[ $attendu ] ) {
		$echecs[] = 'le formulaire rouvert n’a pas « ' . $attendu . ' » rempli';
	}
}
if ( isset( $champs['lieu_dit'] ) && $n['lieu_dit'] !== $champs['lieu_dit'] ) {
	$echecs[] = 'le formulaire ne montre pas la notice telle qu’elle est : ' . $champs['lieu_dit'];
}
if ( $echecs ) {
	foreach ( $echecs as $e ) {
		echo '::error::', $e, "\n";
	}
	exit( 1 );
}

// Le responsable corrige le lieu-dit, garde ses figures et répond.
$champs['notice_archeomed_envoi']  = '1';
$champs['lieu_dit']               .= ' (repris par le responsable)';
$champs['reponse_au_coordinateur'] = $n['reponse'];
foreach ( array_keys( $champs ) as $cle ) {
	if ( preg_match( '/^garde_titre\[(\d+)\]$/', $cle, $m ) ) {
		$champs[ 'garde_action[' . $m[1] . ']' ] = 'garder';
	}
}
sleep( 4 );   // le délai minimal de trois secondes entre l'affichage et l'envoi

$envoi = requete( $site . '/', $champs );
if ( $envoi['code'] < 300 || $envoi['code'] >= 400 || false === strpos( $envoi['lieu'], 'notice_corrigee=1' ) || false === strpos( $envoi['lieu'], 'notice_demande=1' ) ) {
	$echecs[] = 'la correction du responsable n’est pas passée : ' . $envoi['code'] . ' ' . $envoi['lieu'];
}

// Le même lien, rouvert : il a servi, il se dit expiré.
$rouvert = requete( $n['lien'] );
if ( false === strpos( $rouvert['corps'], 'id="na-lien-expire"' ) || false === strpos( $rouvert['corps'], 'Ce lien de correction a expiré' ) ) {
	$echecs[] = 'le lien rouvert ne se dit pas expiré (' . $rouvert['code'] . ')';
}
// La feuille de style du formulaire nomme la citation sur toute page : on cherche l'élément, non le mot.
$dom_r = new DOMDocument();
@$dom_r->loadHTML( '<?xml encoding="utf-8" ?>' . $rouvert['corps'] );
$xp_r = new DOMXPath( $dom_r );
if ( null !== texte_de( $xp_r, '//blockquote[contains(concat(" ", normalize-space(@class), " "), " na-demande-message ")]' )
	|| null !== texte_de( $xp_r, '//div[@id="na-demande"]' )
	|| false !== strpos( $rouvert['corps'], 'name="reponse_au_coordinateur"' ) ) {
	$echecs[] = 'le lien rouvert montre encore la demande';
}

// Le même formulaire, renvoyé : refusé, rien d'enregistré.
$redite = requete( $site . '/', $champs );
if ( false === strpos( $redite['lieu'], 'notice_erreur=perimee' ) ) {
	$echecs[] = 'le formulaire renvoyé par le même lien n’est pas refusé : ' . $redite['code'] . ' ' . $redite['lieu'];
} else {
	// Le formulaire porte _wp_http_referer, chemin sans hôte : la page du
	// refus en vient, et c'est au navigateur de la rattacher au site.
	$adresse = preg_match( '#^https?://#', $redite['lieu'] ) ? $redite['lieu']
		: preg_replace( '#^(https?://[^/]+).*$#', '$1', $site ) . '/' . ltrim( $redite['lieu'], '/' );
	$refus   = requete( $adresse );
	if ( false === strpos( $refus['corps'], 'Ce lien de correction n’est plus valable' ) ) {
		$echecs[] = 'la page du refus ne dit pas le lien expiré (' . $refus['code'] . ')';
	}
}

foreach ( $echecs as $e ) {
	echo '::error::', $e, "\n";
}
if ( $echecs ) {
	exit( 1 );
}
echo "Le lien ouvre la demande ; la correction passe ; le même lien, rouvert ou renvoyé, est refusé.\n";
