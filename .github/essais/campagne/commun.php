<?php
/** Ce que les vérifications de la campagne partagent. */

function na_ws( $s ) {
	return trim( preg_replace( '/[\s\p{Z}]+/u', ' ', (string) $s ) );
}
function na_lignes( $chemin ) {
	$l = array();
	foreach ( is_file( $chemin ) ? file( $chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $ligne ) {
		$l[] = json_decode( $ligne, true );
	}
	return $l;
}
function na_compter( &$table, $cle, $combien = 1 ) {
	$table[ $cle ] = ( isset( $table[ $cle ] ) ? $table[ $cle ] : 0 ) + $combien;
}
function na_tableau( $titres, $lignes ) {
	$s = '| ' . implode( ' | ', $titres ) . " |\n|" . str_repeat( ' --- |', count( $titres ) ) . "\n";
	foreach ( $lignes as $l ) {
		$s .= '| ' . implode( ' | ', array_map( function ( $v ) {
			return str_replace( array( '|', "\n" ), array( '/', ' ' ), (string) $v );
		}, $l ) ) . " |\n";
	}
	return $s . "\n";
}
