<?php
/**
 * Le formulaire tel qu'un navigateur l'enverrait, lu dans la page : ce que
 * partagent les essais qui corrigent une notice par son lien, celui des
 * auteurs (corrections.php) et celui du responsable sollicité par un
 * coordinateur (demande-http.php).
 */

/**
 * Ce qu'un navigateur enverrait du formulaire tel que la page le montre :
 * les champs non désactivés, les cases cochées seulement, l'option choisie
 * de chaque liste. Les « nom[] » prennent leur rang, un tableau PHP ne
 * pouvant porter deux fois la même clef.
 */
function champs_du_formulaire( $page ) {
	$dom = new DOMDocument();
	@$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $page );
	$xp     = new DOMXPath( $dom );
	$champs = array();
	$rangs  = array();
	$poser  = function ( $nom, $valeur ) use ( &$champs, &$rangs ) {
		if ( '[]' === substr( $nom, -2 ) ) {
			$base         = substr( $nom, 0, -2 );
			$rangs[ $base ] = isset( $rangs[ $base ] ) ? $rangs[ $base ] + 1 : 0;
			$nom          = $base . '[' . $rangs[ $base ] . ']';
		}
		$champs[ $nom ] = $valeur;
	};
	foreach ( $xp->query( '//form[@id="na-form"]//input[@name]' ) as $e ) {
		$type = strtolower( $e->getAttribute( 'type' ) );
		if ( $e->hasAttribute( 'disabled' ) || in_array( $type, array( 'file', 'submit', 'button', 'image', 'reset' ), true ) ) {
			continue;
		}
		if ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $e->hasAttribute( 'checked' ) ) {
			continue;
		}
		$poser( $e->getAttribute( 'name' ), $e->hasAttribute( 'value' ) ? $e->getAttribute( 'value' ) : 'on' );
	}
	foreach ( $xp->query( '//form[@id="na-form"]//textarea[@name]' ) as $e ) {
		if ( ! $e->hasAttribute( 'disabled' ) ) {
			$poser( $e->getAttribute( 'name' ), $e->textContent );
		}
	}
	foreach ( $xp->query( '//form[@id="na-form"]//select[@name]' ) as $e ) {
		if ( $e->hasAttribute( 'disabled' ) ) {
			continue;
		}
		$choisies = $xp->query( './/option[@selected]', $e );
		if ( 0 === $choisies->length && ! $e->hasAttribute( 'multiple' ) ) {
			$choisies = $xp->query( './/option[1]', $e );
		}
		foreach ( $choisies as $o ) {
			$poser( $e->getAttribute( 'name' ), $o->hasAttribute( 'value' ) ? $o->getAttribute( 'value' ) : $o->textContent );
		}
	}
	return $champs;
}
