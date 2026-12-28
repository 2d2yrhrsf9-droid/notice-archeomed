<?php
/**
 * Dépose la campagne composée par generer.php, par HTTP, comme des
 * navigateurs : la page, le jeton et l'heure, le délai, l'envoi en
 * « multipart ». La moitié des envois passe comme le fait le script du
 * formulaire (réponse JSON), l'autre comme un formulaire sans script.
 *
 * Usage : php deposer.php <adresse du site> <dossier> <NA_PAGE_ID>
 *
 * D'abord cent dix envois à la même seconde, les plafonds du plugin en
 * place ; puis les plafonds sont levés (/tmp/na-plafonds-leves) et le reste
 * suit, par salves de vingt à cinquante et au fil de l'eau.
 */

$site    = rtrim( $argv[1], '/' );
$dossier = rtrim( $argv[2], '/' );
$page_id = $argv[3];
$plan    = json_decode( file_get_contents( $dossier . '/plan.json' ), true );
mt_srand( 7 );
$journal = fopen( $dossier . '/envois.jsonl', 'w' );

function champs( $a ) {
	$x = $a['notice'];
	$c = array(
		'notice_archeomed_envoi' => '1', 'na_website' => '',
		'rubrique_principale' => $x['rubrique'], 'commune[0]' => $x['commune'], 'departement' => $x['departement'],
		'lieu_dit' => $x['lieu_dit'], 'annee' => $x['annee'], 'organisme[0]' => $x['organisme'], 'id_patriarche' => $x['patriarche'],
		'resp_prenom' => $x['prenom'], 'resp_nom' => $x['nom'], 'resp_email' => $x['email'], 'resp_inst' => $x['organisme'],
		'texte_notice' => $x['js'] ? 'b64:' . base64_encode( $x['texte'] ) : $x['texte'],
		'pactols_periods' => '[{"label":"haut Moyen Âge","ark":""}]',
		'pactols_subjects' => '[{"label":"habitat","ark":""},{"label":"four de potier","ark":""}]',
	);
	$c = array_merge( $c, $x['plus'] );
	if ( '' !== $x['matiere'] ) {
		$c['rubrique_matiere'] = $x['matiere'];
	}
	if ( '' !== $x['cadre'] ) {
		$c['cadre[0]'] = $x['cadre'];
	}
	foreach ( $x['natures'] as $i => $nature ) {
		$c[ "nature[$i]" ] = $nature;
	}
	$a_part = false;
	foreach ( $x['figures'] as $f ) {
		$a_part = $a_part || 'a_part' === $f['format'];
	}
	foreach ( $x['figures'] as $i => $f ) {
		$c[ "illus_titre[$i]" ]   = $f['titre'];
		$c[ "illus_legende[$i]" ] = $f['legende'];
		$c[ "illus_credits[$i]" ] = $f['credits'];
		$c[ "illus_type[$i]" ]    = $f['type'];
		$c[ "illus_alt[$i]" ]     = str_replace( "\n", "\r\n", $f['alt'] );
		if ( $a_part ) {
			$ici                        = 'a_part' === $f['format'];
			$c[ "illus_source[$i]" ]    = $ici ? 'a_part' : 'fichier';
			$c[ "illus_lien[$i]" ]      = $ici ? 'https://transfert.example.invalid/d/' . $x['n'] . '-' . $i : '';
			$c[ "illus_jusqua[$i]" ]    = $ici ? gmdate( 'Y-m-d', time() + 20 * 86400 ) : '';
			$c[ "illus_nom_envoi[$i]" ] = $ici ? 'original-' . $x['n'] . '.ai' : '';
		}
		if ( 'a_part' !== $f['format'] ) {
			$c[ "illustrations[$i]" ] = new CURLFile( $f['fichier'][0], $f['fichier'][2], $f['fichier'][1] );
		}
		if ( ! empty( $f['conv'] ) ) {
			$r = $i + 1;
			$c[ "na_conv_hr_$r" ] = new CURLFile( $f['conv'] . '-hr.jpg', 'image/jpeg', "conv-$r-hr.jpg" );
			$c[ "na_conv_br_$r" ] = new CURLFile( $f['conv'] . '-br.jpg', 'image/jpeg', "conv-$r-br.jpg" );
		}
	}
	// Le premier envoi d'une reprise.
	if ( 'alt_vide' === $a['defaut'] ) {
		$c['illus_alt[0]'] = '';
	} elseif ( 'texte_long' === $a['defaut'] ) {
		$c['texte_notice'] = $x['texte_long'];
	}
	$img = dirname( $a['dossier'] . '/x' ) . '/images/';
	switch ( $a['defaut'] ) {
		// Toutes les communes : la seconde d'une notice à deux lieux restait,
		// et le plugin, à bon droit, la prenait pour la première.
		case 'commune':
			foreach ( array_keys( $c ) as $cle ) {
				if ( 0 === strpos( $cle, 'commune[' ) ) {
					$c[ $cle ] = '';
				}
			}
			break;
		case 'departement': $c['departement'] = ''; break;
		case 'courriel': $c['resp_email'] = 'pas-une-adresse'; break;
		case 'periode': $c['pactols_periods'] = ''; break;
		case 'sujet': $c['pactols_subjects'] = '[]'; break;
		case 'cadre_exclu': unset( $c['nature[1]'], $c['nature[2]'] ); $c['cadre[0]'] = 'Programmée'; $c['nature[0]'] = 'Diagnostic'; break;
		case 'cadre_seul': $c['cadre[0]'] = 'Préventive'; $c['cadre[1]'] = 'Programmée'; $c['nature[0]'] = 'Fouille'; break;
		case 'cadre_absent': unset( $c['cadre[0]'], $c['nature[1]'], $c['nature[2]'] ); $c['nature[0]'] = 'Fouille'; break;
		case 'matiere': $c['rubrique_principale'] = 'V. Installations artisanales'; unset( $c['rubrique_matiere'] ); break;
		case 'texte_vide': $c['texte_notice'] = ''; break;
		case 'piege': $c['na_website'] = 'https://robot.example.invalid/'; break;
		case 'png':
		case 'lourd42':
		case 'lourd70':
		case 'trop_de_figures':
			foreach ( array_keys( $c ) as $cle ) {
				if ( preg_match( '/^(illus|na_conv)/', $cle ) ) {
					unset( $c[ $cle ] );
				}
			}
			$fichier = array( 'png' => 'transparence.png', 'lourd42' => 'lourd42.jpg', 'lourd70' => 'lourd70.jpg', 'trop_de_figures' => 'vignette1.jpg' )[ $a['defaut'] ];
			for ( $i = 0; $i < ( 'trop_de_figures' === $a['defaut'] ? 4 : 1 ); $i++ ) {
				$c[ "illustrations[$i]" ] = new CURLFile( $img . $fichier, 'png' === $a['defaut'] ? 'image/png' : 'image/jpeg', ( $i + 1 ) . '-' . $fichier );
				$c[ "illus_titre[$i]" ]   = 'Figure en trop';
				$c[ "illus_legende[$i]" ] = '';
				$c[ "illus_credits[$i]" ] = 'Essai';
				$c[ "illus_type[$i]" ]    = 'photo';
				$c[ "illus_alt[$i]" ]     = 'Un mur vu depuis le nord.';
			}
			break;
	}
	return $c;
}

/**
 * Mène une liste d'envois : chacun à son heure (« depart », en secondes
 * depuis le début), la page d'abord, l'envoi « delai » secondes plus tard.
 * Rend, par envoi, ce que le serveur a répondu.
 */
function mener( $envois ) {
	global $site, $page_id, $journal;
	$multi  = curl_multi_init();
	$debut  = microtime( true );
	$enCours = array();
	$resultats = array();
	foreach ( $envois as $i => $e ) {
		$envois[ $i ]['etape'] = 'attend';
	}
	$restants = count( $envois );
	while ( $restants > 0 ) {
		$t = microtime( true ) - $debut;
		foreach ( $envois as $i => $e ) {
			if ( 'attend' === $e['etape'] && $t >= $e['depart'] ) {
				$c = curl_init( $site . '/?page_id=' . $page_id );
				curl_setopt_array( $c, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 900,
					CURLOPT_HTTPHEADER => array( 'X-Forwarded-For: ' . $e['ip'] ) ) );
				curl_multi_add_handle( $multi, $c );
				$enCours[ (int) $c ] = array( $i, $c );
				$envois[ $i ]['etape'] = 'page';
			} elseif ( 'prete' === $e['etape'] && $t >= $e['envoi_a'] ) {
				$champs = champs( $e );
				$champs['notice_archeomed_nonce'] = $e['jeton'];
				$champs['na_ts']                  = $e['ts'];
				$entetes = array( 'X-Forwarded-For: ' . $e['ip'], 'Expect:' );
				if ( $e['notice']['js'] ) {
					$champs['na_arriere_plan'] = '1';
					$champs['na_page']         = substr( md5( $e['cle'] . microtime() ), 0, 24 );
				}
				$c = curl_init( $site . '/?page_id=' . $page_id );
				curl_setopt_array( $c, array( CURLOPT_POST => true, CURLOPT_POSTFIELDS => $champs, CURLOPT_RETURNTRANSFER => true,
					CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 900, CURLOPT_HTTPHEADER => $entetes ) );
				curl_multi_add_handle( $multi, $c );
				$enCours[ (int) $c ] = array( $i, $c );
				$envois[ $i ]['etape'] = 'envoi';
			}
		}
		curl_multi_exec( $multi, $actif );
		curl_multi_select( $multi, 0.05 );
		if ( ! $actif ) {
			usleep( 50000 );
		}
		while ( $info = curl_multi_info_read( $multi ) ) {
			$c = $info['handle'];
			list( $i ) = $enCours[ (int) $c ];
			unset( $enCours[ (int) $c ] );
			$corps = (string) curl_multi_getcontent( $c );
			$code  = curl_getinfo( $c, CURLINFO_HTTP_CODE );
			$e     = $envois[ $i ];
			if ( 'page' === $e['etape'] ) {
				if ( preg_match( '/name="notice_archeomed_nonce" value="([^"]+)"/', $corps, $j ) && preg_match( '/name="na_ts" value="([^"]+)"/', $corps, $ts ) ) {
					$envois[ $i ]['jeton']   = $j[1];
					$envois[ $i ]['ts']      = $ts[1];
					$envois[ $i ]['etape']   = 'prete';
					$envois[ $i ]['envoi_a'] = max( microtime( true ) - $debut + 4, $e['envoi_au_plus_tot'] );
				} else {
					$resultats[ $i ] = array( 'issue' => 'page_illisible', 'code' => $code, 'erreur' => curl_error( $c ), 'duree' => 0 );
					$envois[ $i ]['etape'] = 'fini';
					--$restants;
				}
			} else {
				$lieu = '';
				$tete = substr( $corps, 0, (int) curl_getinfo( $c, CURLINFO_HEADER_SIZE ) );
				$suite = substr( $corps, strlen( $tete ) );
				if ( preg_match( '/^Location:\s*(.+)$/mi', $tete, $m ) ) {
					$lieu = trim( $m[1] );
				}
				$json = json_decode( $suite, true );
				if ( isset( $json['redirect'] ) ) {
					$lieu = $json['redirect'];
				}
				parse_str( (string) parse_url( html_entity_decode( $lieu ), PHP_URL_QUERY ), $q );
				if ( isset( $q['notice_envoyee'] ) && '1' === $q['notice_envoyee'] ) {
					$issue = 'acceptee';
				} elseif ( isset( $q['notice_envoyee'] ) ) {
					$issue = 'refus:' . ( isset( $q['notice_erreur'] ) ? $q['notice_erreur'] : '?' );
				} else {
					$issue = 'anomalie';
				}
				$resultats[ $i ] = array( 'issue' => $issue, 'code' => $code, 'ref' => isset( $q['notice_ref'] ) ? $q['notice_ref'] : '',
					'champs' => isset( $q['notice_champs'] ) ? $q['notice_champs'] : '', 'sans_fichiers' => isset( $q['notice_sans_fichiers'] ),
					'lieu' => $lieu, 'erreur' => curl_error( $c ), 'duree' => round( curl_getinfo( $c, CURLINFO_TOTAL_TIME ), 2 ),
					'extrait' => 'anomalie' === $issue ? mb_substr( strip_tags( $suite ), 0, 600 ) : '' );
				// La saisie est-elle rendue à qui a été refusé ?
				if ( 0 === strpos( $issue, 'refus' ) && in_array( $e['defaut'], array( 'alt_vide', 'texte_long', 'courriel', 'periode' ), true ) && '' !== $lieu ) {
					$h = curl_init( html_entity_decode( $lieu ) );
					curl_setopt_array( $h, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 300, CURLOPT_HTTPHEADER => array( 'X-Forwarded-For: ' . $e['ip'] ) ) );
					$p = (string) curl_exec( $h );
					$resultats[ $i ]['saisie'] = false !== strpos( $p, htmlspecialchars( $e['notice']['lieu_dit'], ENT_QUOTES ) )
						&& preg_match( '/name="texte_notice" id="na-texte-notice" value="[^"]{100,}/', $p )
						&& false !== strpos( $p, $e['notice']['patriarche'] );
					$resultats[ $i ]['saisie_alts'] = preg_match_all( '/illus_alt/', $p );
				}
				$resultats[ $i ] += array( 'cle' => $e['cle'], 'n' => $e['notice']['n'], 'defaut' => $e['defaut'], 'phase' => $e['phase'], 'heure' => time() );
				fwrite( $journal, json_encode( $resultats[ $i ], JSON_UNESCAPED_UNICODE ) . "\n" );
				$envois[ $i ]['etape'] = 'fini';
				--$restants;
			}
			curl_multi_remove_handle( $multi, $c );
		}
	}
	return array( $resultats, microtime( true ) - $debut );
}

$ip = 0;
function envoi( $notice, $defaut, $phase, $depart, $plus_tot = 0 ) {
	global $ip, $dossier;
	++$ip;
	return array( 'notice' => $notice, 'defaut' => $defaut, 'phase' => $phase, 'depart' => $depart, 'envoi_au_plus_tot' => $plus_tot,
		'ip' => '10.' . ( ( $ip >> 16 ) & 255 ) . '.' . ( ( $ip >> 8 ) & 255 ) . '.' . ( $ip & 255 ), 'cle' => $notice['n'] . '-' . $phase . '-' . $defaut . '-' . $ip, 'dossier' => $dossier );
}
function bilan( $nom, $resultats, $duree ) {
	$par = array();
	foreach ( $resultats as $r ) {
		$par[ $r['issue'] ] = isset( $par[ $r['issue'] ] ) ? $par[ $r['issue'] ] + 1 : 1;
	}
	echo $nom, ' : ', count( $resultats ), ' envois en ', round( $duree ), ' s — ', json_encode( $par ), "\n";
	return array( 'envois' => count( $resultats ), 'duree' => round( $duree ), 'issues' => $par );
}
$bilans  = array();
$notices = $plan['notices'];

// ── Les plafonds en place : cent dix envois à la même seconde ──────────────
$premiers = array();
$i        = 0;
$retenus  = array();
while ( count( $premiers ) < 110 ) {
	if ( empty( $notices[ $i ]['avant'] ) ) {
		$premiers[] = envoi( $notices[ $i ], '', 'plafonds', 0, 45 );
		$retenus[ $i ] = true;
	}
	++$i;
}
list( $r, $d ) = mener( $premiers );
$bilans['plafonds'] = bilan( 'Plafonds en place', $r, $d );
$a_refaire = array();
foreach ( $r as $k => $un ) {
	if ( 'acceptee' !== $un['issue'] ) {
		$a_refaire[] = $premiers[ $k ]['notice'];
	}
}
$bilans['compteur'] = trim( (string) shell_exec( 'wp --path=/tmp/wp db query "SELECT GROUP_CONCAT(option_value) FROM wp_options WHERE option_name LIKE \'na\\_compteur\\_%\\_na\\_envois\\_global\'" --skip-column-names 2>&1' ) );
echo 'Compteur des dépôts de toute la revue après la première salve : ', $bilans['compteur'], "\n";
touch( '/tmp/na-plafonds-leves' );
sleep( 2 );

// ── Le reste ───────────────────────────────────────────────────────────────
$reste = $a_refaire;
foreach ( $notices as $k => $notice ) {
	if ( empty( $retenus[ $k ] ) ) {
		$reste[] = $notice;
	}
}
$envois  = array();
$suites  = array();
$refus   = $plan['refus'];
$t       = 0.0;
$salves  = 0;
$rang    = 0;
while ( $reste ) {
	// Une salve, puis une cinquantaine au fil de l'eau.
	$taille = mt_rand( 20, 50 );
	foreach ( array_splice( $reste, 0, $taille ) as $notice ) {
		$defaut = isset( $notice['avant'] ) ? $notice['avant'] : '';
		$envois[] = envoi( $notice, $defaut, 'salve' . $salves, $t, $t + 25 );
	}
	++$salves;
	$t += 30;
	foreach ( array_splice( $reste, 0, mt_rand( 40, 70 ) ) as $notice ) {
		$defaut = isset( $notice['avant'] ) ? $notice['avant'] : '';
		$envois[] = envoi( $notice, $defaut, 'fil', $t );
		$t += mt_rand( 1, 10 ) / 10;
		if ( $refus && 0 === ++$rang % 16 ) {
			$faux      = $notice;
			$faux['n'] = 0;
			$envois[]  = envoi( $faux, array_shift( $refus ), 'invalide', $t );
		}
	}
}
foreach ( $refus as $sorte ) {
	$faux      = $notices[ mt_rand( 0, 999 ) ];
	$faux['n'] = 0;
	$envois[]  = envoi( $faux, $sorte, 'invalide', $t );
	$t        += 1;
}
list( $r, $d ) = mener( $envois );
$bilans['campagne'] = bilan( 'Campagne', $r, $d );
$bilans['salves']   = $salves;

// ── Les refusés corrigent et renvoient ─────────────────────────────────────
$suite = array();
foreach ( $r as $k => $un ) {
	$e = $envois[ $k ];
	if ( 'invalide' !== $e['phase'] && 'acceptee' !== $un['issue'] ) {
		$suite[] = envoi( $e['notice'], '', 'reprise', count( $suite ) * 0.5 );
	}
}
list( $r, $d ) = mener( $suite );
$bilans['reprises'] = bilan( 'Reprises', $r, $d );
file_put_contents( $dossier . '/bilans.json', json_encode( $bilans ) );
