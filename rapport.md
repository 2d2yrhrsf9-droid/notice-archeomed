# Campagne fictive de dépôts

Run 52258129833, version 3.128, 2026-12-28 09:11 UTC.

WordPress jetable dans la machine de GitHub : MariaDB, cinq processus PHP (8.3, Imagick), « max_execution_time » 120 s, 64 Mo par envoi, mémoire 256 Mo, protection anti-robot suspendue, faux sDrive, sites extérieurs bloqués.

## Les écarts relevés

### Word au XML mal formé (1000)

- notice 1, réf. PBQWFK
- notice 2, réf. SUUCUX
- notice 3, réf. ZSQMHD
- notice 4, réf. U5C2FQ
- notice 5, réf. 7WMEFH
- notice 6, réf. ZXZOR3
- notice 7, réf. 9FSPPC
- notice 8, réf. 6CGOD7
- … 992 autres (anomalies.json).

### Texte de remplacement absent ou différent (pdf) (125)

- notice 3 fig. 1 (deja_nature), réf. ZSQMHD : attendu « Planche montrant un four circulaire. » ; au Word :
- notice 13 fig. 2 (legende), réf. CLSKEL : attendu « Les vestiges du bâtiment principal après le décapage complet. » ; au Word :
- notice 13 fig. 3 (bon), réf. CLSKEL : attendu « Carte. Une cave voûtée, pris depuis la tour. » ; au Word :
- notice 14 fig. 2 (bon), réf. SM9CQ2 : attendu « Carte. Une cave voûtée, pris depuis la tour. » ; au Word : Diagramme montrant un four circulaire.
- notice 15 fig. 1 (description), réf. D4INS3 : attendu « Carte. Deux bâtiments sur poteaux, avec une mire au premier plan. Au nord, une cave voûtée. Au sud, le chevet de l’église. Les effectifs sont de douze fosses, huit silos et deux puits. » ; au Word :
- notice 21 fig. 1 (description), réf. JGBQUV : attendu « Plan. Deux bâtiments sur poteaux, pris depuis la tour. Au nord, le chevet de l’église. Au sud, deux bâtiments sur poteaux. Les effectifs sont de douze fosses, huit silos et deux puits. » ; au Word : Carte. Les structures de la phase II recoupent le bâtiment IV.
- notice 22 fig. 2 (bon), réf. ZSPJRX : attendu « Graphique. Le chevet de l’église, vu depuis le nord. » ; au Word :
- notice 28 fig. 1 (bon), réf. WXBYIF : attendu « Un four circulaire, avec une mire au premier plan. » ; au Word :
- … 117 autres (anomalies.json).

Pour reproduire un écart : « notice N » est la notice N de « plan.json » (tous ses champs, figures et textes), déposée par « .github/essais/campagne/deposer.php » ; son adresse est resp.cN@example.invalid.

## Les dépôts

1081 envois ; **1000 notices acceptées** sur 1000 composées.
Temps de réponse d’un envoi : médiane 0.37 s, 95 % sous 2.9 s, maximum 14.81 s (les salves font attendre leur tour devant cinq processus).

- Cent dix à la même seconde, plafonds du plugin en place : 110 envois en 49 s — {"acceptee":110}
- Campagne, plafonds levés : 932 envois en 640 s — {"refus:champs":46,"refus:texte_long":17,"acceptee":851,"refus:texte":2,"refus:fichier_format":6,"refus:fichiers_total":4,"refus:trop_lourd":2,"refus:piege":2,"refus:fichiers_nombre":2}
- Reprises des refusés : 39 envois en 25 s — {"acceptee":39}
- 11 salves de vingt à cinquante envois simultanés.

### Envois volontairement invalides

| sorte → réponse | nombre |
| --- | --- |
| cadre_absent → refus:champs (cadre) [HTTP 200] | 3 |
| cadre_exclu → refus:champs (cadre_exclu) [HTTP 302] | 3 |
| cadre_seul → refus:champs (cadre_seul) [HTTP 200] | 1 |
| cadre_seul → refus:champs (cadre_seul) [HTTP 302] | 1 |
| commune → refus:champs (commune) [HTTP 302] | 3 |
| courriel → refus:champs (resp_email) [HTTP 200] | 3 |
| departement → refus:champs (departement) [HTTP 200] | 2 |
| lourd42 → refus:fichiers_total [HTTP 200] | 1 |
| lourd42 → refus:fichiers_total [HTTP 302] | 3 |
| lourd70 → refus:trop_lourd [HTTP 302] | 2 |
| matiere → refus:champs (rubrique_matiere) [HTTP 200] | 3 |
| periode → refus:champs (pactols_periods) [HTTP 200] | 2 |
| periode → refus:champs (pactols_periods) [HTTP 302] | 1 |
| piege → refus:piege [HTTP 200] | 1 |
| piege → refus:piege [HTTP 302] | 1 |
| png → refus:fichier_format [HTTP 200] | 3 |
| png → refus:fichier_format [HTTP 302] | 3 |
| sujet → refus:champs (pactols_subjects) [HTTP 302] | 2 |
| texte_vide → refus:texte (texte) [HTTP 200] | 2 |
| trop_de_figures → refus:fichiers_nombre [HTTP 302] | 2 |

### Refus de notices valables ou à reprendre

| envoi → réponse | nombre |
| --- | --- |
| campagne, alt_vide → refus:champs illus_alt_1 | 22 |
| campagne, texte_long → refus:texte_long  | 17 |

### La saisie rendue après un refus

| cas | nombre |
| --- | --- |
| alt_vide : saisie rendue | 22 |
| texte_long : saisie rendue | 17 |
| courriel : saisie rendue | 3 |
| periode : saisie rendue | 3 |

## La file et les courriels

1000 fiches en base, états : {"envoyee":1000} ; 1000 références distinctes.
2330 courriels interceptés (aucun parti), dont 1000 références distinctes adressées à la rédaction.

| objet (réduit) | nombre |
| --- | --- |
| Copie de votre notice - Archéologie médiévale | 1227 |
| Notice Archéomed - Prény (Meurthe-et-Moselle), Château, salle de l’Échiquier, parcelle ZC N — N — réf. … | 5 |
| Notice Archéomed - Prény (Meurthe-et-Moselle), Prieuré Sainte-Foy, parcelle AB N — N — réf. … | 4 |
| Notice Archéomed - Castelnau-d’Estrétefonds (Haute-Garonne), N, rue des Carmes, parcelle AB N — N — réf. … | 4 |
| Notice Archéomed - Y (Somme), Rue du Four-à-Chaux, parcelle ZC N — N — réf. … | 4 |
| Notice Archéomed - Prény (Meurthe-et-Moselle), Les Grands Champs, parcelle ZC N — N — réf. … | 4 |
| Notice Archéomed - Saint-Denis (Seine-Saint-Denis), Le Clos d’Aumône, parcelle ZC N — N-N — réf. … | 3 |
| Notice Archéomed - L’Isle-Adam (Val-d’Oise), La Butte aux Moines, parcelle OD N — N — réf. … | 3 |
| Notice Archéomed - Caen (Calvados), Lœuilly-le-Bas, parcelle AB N — N — réf. … | 3 |
| Notice Archéomed - Fontevraud-l’Abbaye (Maine-et-Loire), Le Clos d’Aumône, parcelle ZC N — N — réf. … | 3 |
| Notice Archéomed - Castelnau-d’Estrétefonds (Haute-Garonne), La Butte aux Moines, parcelle OD N — N — réf. … | 3 |
| Notice Archéomed - Perpignan (Pyrénées-Orientales), Château, salle de l’Échiquier, parcelle OD N — N-N — réf. … | 3 |
| Notice Archéomed - Ambérieu-en-Bugey (Ain), Rue du Four-à-Chaux, parcelle ZC N — N — réf. … | 3 |
| Notice Archéomed - Saint-Martin-du-Mont (Ain), ZAC de l’Orée, parcelle AB N — N — réf. … | 3 |
| Notice Archéomed - Saint-Martin-du-Mont (Côte-d’Or), N, rue des Carmes, parcelle OD N — N — réf. … | 3 |

## Les figures et leur accessibilité

1622 figures gardées en base. Formats déposés : {"exotique":151,"jpeg":820,"pdf":125,"tiff":147,"cmjn":132,"a_part":106,"petite":106,"immense":35}.

### Avis attendus pour chaque cas de texte alternatif

| cas | figures | avis exactement attendus |
| --- | --- | --- |
| description | 141 | 141 |
| bon | 510 | 510 |
| deja_nature | 132 | 132 |
| abrev | 186 | 186 |
| donnees_absentes | 50 | 50 |
| fichier | 50 | 50 |
| long | 106 | 106 |
| image_de | 70 | 70 |
| tres_long | 60 | 60 |
| legende | 91 | 91 |
| photo3 | 60 | 60 |
| faux_positif | 98 | 98 |
| titre | 68 | 68 |

État d’accessibilité des figures : {"ok":762,"a_verifier":860}.

Word joint au courriel de la rédaction : 1000 lus, 0 absents. Texte de remplacement (`descr`) : **1391 conformes sur 1516** attendus.

### Avis « À vérifier » rangés avec les notices, par genre

| avis (réduit) | nombre |
| --- | --- |
| Fig. N : N,N × N,N pixels, soit N.N × N.N cm à N ppp — sous la norme de N × N cm. Vérifier que la taille d’imp | 1103 |
| Fig. N : «…», dans la description de l’image : la synthèse vocale lit mal les abréviations et les chiffres rom | 186 |
| La fig. N n’est appelée nulle part dans le texte. | 170 |
| Fig. N : la description de l’image fait N caractères, pour N au plus conseillés dans sa première phrase ; le d | 166 |
| Fig. N : N,N × N pixels, soit N.N × N.N cm à N ppp — sous la norme de N × N cm. Vérifier que la taille d’impre | 147 |
| Fig. N : figure de type tableau en image : son contenu ne se lit pas à l’écoute. Recopiez les données (valeurs | 141 |
| Fig. N : figure de type graphique : son contenu ne se lit pas à l’écoute. Recopiez les données (valeurs, série | 124 |
| Fig. N : N × N pixels, soit N.N × N.N cm à N ppp — sous la norme de N × N cm. Vérifier que la taille d’impress | 106 |
| Pas d’institution de rattachement pour le nom du co-responsable («…»). | 91 |
| Fig. N : la description de l’image reprend le complément de légende ; elle ne le répète pas, elle dit ce qu’on | 91 |
| Pas d’institution de rattachement pour le nom du co-auteur («…»). | 77 |
| Le texte appelle la fig. N, mais trois figures seulement sont jointes. | 72 |
| Fig. N : la description de l’image commence par «…», que le lecteur d’écran annonce déjà. | 70 |
| Fig. N : la description de l’image reprend sa légende, au lieu de dire ce qu’on voit. | 68 |
| Coupé au dépôt, faute de place : le texte alternatif de la fig. N (au-delà de N caractères). La fin manque : l | 60 |
| Fig. N : la description de l’image «…» ne dit pas ce qu’on voit ; décrivez-la en une ou deux phrases. | 60 |
| Le texte appelle la fig. N, mais deux figures seulement sont jointes. | 52 |
| Fig. N : la description de l’image «…» est un nom de fichier ; dites plutôt ce qu’on voit. | 50 |
| Le texte appelle la fig. N, mais une figure seulement est jointe. | 46 |

### Notices par rubrique

| rubrique | notices |
| --- | --- |
| I. Constructions et habitats civils – Environnement rural et urbain | 142 |
| II. Constructions et habitats ecclésiastiques | 143 |
| III. Constructions et habitats fortifiés | 143 |
| IV. Sépultures et nécropoles | 143 |
| V. Installations artisanales | 143 |
| VI. Archéologie subaquatique | 143 |
| VII. Diverses chroniques | 143 |

Notices encore à ranger sur le faux sDrive : 0.

## Le planificateur

WP-Cron est resté actif pendant les dépôts, comme sur le site : à la fin des dépôts, 635 notices étaient encore en route.
Quatre passages concurrents, 93 tours, 657 s ; restent en route : 0.
Rangement sur le faux sDrive : 5 notices à ranger au départ, 0 à l'arrivée, 7 s ; état : {"le":1798448428,"raison":"ok","rangees":0}.
Événements restant au tableau de WordPress : 12.

## Le fascicule en Métopes 3.1

Liste des notices dans l’administration : HTTP 200 en 0.2 s.

| rubrique | notices | retrouvées | images | taille | par le web (120 s au plus) | en ligne de commande |
| --- | --- | --- | --- | --- | --- | --- |
| I. Constructions et habitats civils – Environnement rural et urbain | 142 | 142 | 193 | 22765 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| II. Constructions et habitats ecclésiastiques | 143 | 143 | 195 | 22743 Ko XML MAL FORMÉ | HTTP 200 en 1.2 s |  |
| III. Constructions et habitats fortifiés | 143 | 143 | 211 | 25084 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| IV. Sépultures et nécropoles | 143 | 143 | 203 | 23661 Ko XML MAL FORMÉ | HTTP 200 en 1.2 s |  |
| V. Installations artisanales | 143 | 143 | 205 | 23698 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| VI. Archéologie subaquatique | 143 | 143 | 195 | 22170 Ko XML MAL FORMÉ | HTTP 200 en 1.2 s |  |
| VII. Diverses chroniques | 143 | 143 | 189 | 21577 Ko XML MAL FORMÉ | HTTP 200 en 1.2 s |  |

## Le fascicule en Métopes 3.2

Liste des notices dans l’administration : HTTP 200 en 0.1 s.

| rubrique | notices | retrouvées | images | taille | par le web (120 s au plus) | en ligne de commande |
| --- | --- | --- | --- | --- | --- | --- |
| I. Constructions et habitats civils – Environnement rural et urbain | 142 | 142 | 193 | 22769 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| II. Constructions et habitats ecclésiastiques | 143 | 143 | 195 | 22748 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| III. Constructions et habitats fortifiés | 143 | 143 | 211 | 25088 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| IV. Sépultures et nécropoles | 143 | 143 | 203 | 23665 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| V. Installations artisanales | 143 | 143 | 205 | 23702 Ko XML MAL FORMÉ | HTTP 200 en 1.3 s |  |
| VI. Archéologie subaquatique | 143 | 143 | 195 | 22174 Ko XML MAL FORMÉ | HTTP 200 en 1.2 s |  |
| VII. Diverses chroniques | 143 | 143 | 189 | 21581 Ko XML MAL FORMÉ | HTTP 200 en 1.2 s |  |

## L'export du numéro sur le faux sDrive

Durée : 653 s ; export encore en cours : non. Pas manqués : 0.

- I. Constructions et habitats civils – Environnement rural et urbain : ok, 405 fichiers, 209 figures, 51 avis au lisez-moi
- II. Constructions et habitats ecclésiastiques : ok, 413 fichiers, 215 figures, 54 avis au lisez-moi
- III. Constructions et habitats fortifiés : ok, 436 fichiers, 222 figures, 37 avis au lisez-moi
- IV. Sépultures et nécropoles : ok, 428 fichiers, 222 figures, 61 avis au lisez-moi
- V. Installations artisanales : ok, 431 fichiers, 223 figures, 48 avis au lisez-moi
- VI. Archéologie subaquatique : ok, 415 fichiers, 217 figures, 54 avis au lisez-moi
- VII. Diverses chroniques : ok, 400 fichiers, 208 figures, 51 avis au lisez-moi

## Aucun courriel sorti

- courriels interceptés par « pre_wp_mail » : 2330 ;
- passés par « sendmail » malgré tout : 0 ;
- paquets vers un port SMTP (tous rejetés) : 0 ;
- serveur SMTP à l'écoute sur la machine : 0.

## Le journal de WordPress

- erreurs fatales PHP : 0 ; avertissements : 7 ; notices : 0 ; obsolescences : 0 ; erreurs de la base : 0.

Messages les plus fréquents (nombres remplacés) :

         22 Notice Archeomed: missing required fields: illus_alt_N
         17 Notice Archeomed: notice text over the word limit.
          6 Notice Archeomed: upload error: upload_ext
          5 PHP Warning:  wp_update_plugins(): An unexpected error occurred. Something may be wrong with WordPress.org or this server&#N;s configuration. If you continue to have problems, please try the <a href="https://wordpress.or
          4 Notice Archeomed: upload error: upload_total_size
          3 Notice Archeomed: missing required fields: rubrique_matiere
          3 Notice Archeomed: missing required fields: resp_email
          3 Notice Archeomed: missing required fields: pactols_periods
          3 Notice Archeomed: missing required fields: commune
          3 Notice Archeomed: missing required fields: cadre_exclu
          3 Notice Archeomed: missing required fields: cadre
          2 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-hDJUANVpNONUbdMlxBZNfNjbyywCG.pdf) ; l'original la remplacera.
          2 Notice Archeomed: upload error: upload_too_many
          2 Notice Archeomed: requête de N octets vidée par post_max_size.
          2 Notice Archeomed: missing required fields: texte
          2 Notice Archeomed: missing required fields: pactols_subjects
          2 Notice Archeomed: missing required fields: departement
          2 Notice Archeomed: missing required fields: cadre_seul
          2 Notice Archeomed: honeypot triggered.
          1 PHP Warning:  wp_version_check(): An unexpected error occurred. Something may be wrong with WordPress.org or this server&#N;s configuration. If you continue to have problems, please try the <a href="https://wordpress.org
          1 PHP Warning:  wp_update_themes(): An unexpected error occurred. Something may be wrong with WordPress.org or this server&#N;s configuration. If you continue to have problems, please try the <a href="https://wordpress.org
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-zzNqweaNnDqcBGNUiLOxzLiHRYNMlNik.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-ykMNRtNseIJTNEpFmLxOYXAXLnakWNRt.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-yNqWlNbNlpYmyNfwLaBZcZkNlEDNpY.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-yNNdecUdaIMLNXpLCNpGHBphgwAJiqKk.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-xSFPjNYSNyakrpNIRUiBIcXdNvNFNL.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-xEdbZkngNVjFPnKbsmamNZLNKoNqFRci.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-wNXcssNFmYkcNzpVXNcfPQCJRXiZEhZc.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-vNmVyKKnyKCHOaJtWmpUgiNpNuenXeC.pdf) ; l'original la remplacera.
          1 Notice Archeomed: version allégée de la figure N impossible (N-notice-archeomed-garde-uifBINqutCNGNEisNPNggzDSHqzNyyy.pdf) ; l'original la remplacera.

## Le serveur web

Réponses par code :    2098 [200]:     523 [302]: 

          1 [3088] [Mon Dec 28 08:48:53 2026] PHP Warning:  POST Content-Length of 73587921 bytes exceeds the limit of 67108864 bytes in Unknown on line 0
          1 [3078] [Mon Dec 28 08:48:54 2026] PHP Warning:  POST Content-Length of 73584609 bytes exceeds the limit of 67108864 bytes in Unknown on line 0

## La place occupée

| dossier | taille |
| --- | --- |
| wp-content/uploads | 949M |
| temporaire du plugin | 4.0K |
| faux sDrive | 4.2G |
| le site entier | 1.1G |
| base de données | 38 Mo |

Le quota réel est de 2 Go. La mesure ci-dessus est prise après le rangement sur sDrive et l'export.

