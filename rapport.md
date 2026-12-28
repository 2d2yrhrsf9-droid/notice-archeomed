# Campagne fictive de dépôts

Run 52284009216, version 3.130, 2026-12-28 11:41 UTC.

WordPress jetable dans la machine de GitHub : MariaDB, cinq processus PHP (8.3, Imagick), « max_execution_time » 120 s, 64 Mo par envoi, mémoire 256 Mo, protection anti-robot suspendue, faux sDrive, sites extérieurs bloqués.

## Les écarts relevés

Aucun écart entre l’attendu et le constaté.

Pour reproduire un écart : « notice N » est la notice N de « plan.json » (tous ses champs, figures et textes), déposée par « .github/essais/campagne/deposer.php » ; son adresse est resp.cN@example.invalid.

## Les dépôts

1952 envois ; **100 notices acceptées** sur 1000 composées.
Temps de réponse d’un envoi : médiane 0.02 s, 95 % sous 0.49 s, maximum 2.48 s (les salves font attendre leur tour devant cinq processus).

- Cent dix à la même seconde, plafonds du plugin en place : 110 envois en 48 s — {"acceptee":100,"refus:quota":10}
- Campagne, plafonds levés : 942 envois en 640 s — {"refus:quota":938,"refus:trop_lourd":2,"refus:piege":2}
- Reprises des refusés : 900 envois en 454 s — {"refus:quota":900}
- 11 salves de vingt à cinquante envois simultanés.

### Envois volontairement invalides

| sorte → réponse | nombre |
| --- | --- |
| cadre_absent → refus:quota [HTTP 200] | 3 |
| cadre_exclu → refus:quota [HTTP 302] | 3 |
| cadre_seul → refus:quota [HTTP 200] | 1 |
| cadre_seul → refus:quota [HTTP 302] | 1 |
| commune → refus:quota [HTTP 302] | 3 |
| courriel → refus:quota [HTTP 200] | 3 |
| departement → refus:quota [HTTP 200] | 2 |
| lourd42 → refus:quota [HTTP 200] | 1 |
| lourd42 → refus:quota [HTTP 302] | 3 |
| lourd70 → refus:trop_lourd [HTTP 302] | 2 |
| matiere → refus:quota [HTTP 200] | 3 |
| periode → refus:quota [HTTP 200] | 2 |
| periode → refus:quota [HTTP 302] | 1 |
| piege → refus:piege [HTTP 200] | 1 |
| piege → refus:piege [HTTP 302] | 1 |
| png → refus:quota [HTTP 200] | 3 |
| png → refus:quota [HTTP 302] | 3 |
| sujet → refus:quota [HTTP 302] | 2 |
| texte_vide → refus:quota [HTTP 200] | 2 |
| trop_de_figures → refus:quota [HTTP 302] | 2 |

### Refus de notices valables ou à reprendre

| envoi → réponse | nombre |
| --- | --- |
| campagne → refus:quota  | 861 |
| campagne, alt_vide → refus:quota  | 22 |
| campagne, texte_long → refus:quota  | 17 |
| plafonds → refus:quota  | 10 |
| reprise → refus:quota  | 900 |

### La saisie rendue après un refus

| cas | nombre |
| --- | --- |
| texte_long : saisie rendue | 17 |
| alt_vide : saisie rendue | 22 |
| courriel : saisie rendue | 3 |
| periode : saisie rendue | 3 |

## La file et les courriels

100 fiches en base, états : {"envoyee":100} ; 100 références distinctes.
231 courriels interceptés (aucun parti), dont 100 références distinctes adressées à la rédaction.

| objet (réduit) | nombre |
| --- | --- |
| Copie de votre notice - Archéologie médiévale | 123 |
| Notice Archéomed - Cluny (Saône-et-Loire), Prieuré Sainte-Foy, parcelle ZC N — N — réf. … | 2 |
| Notice Archéomed - Saint-Martin-du-Mont (Saône-et-Loire), La Butte aux Moines, parcelle ZC N — N — réf. … | 2 |
| Notice Archéomed - Saint-Denis (Seine-Saint-Denis), N, rue des Carmes, parcelle ZC N — N — réf. … | 1 |
| Notice Archéomed - Saint-Denis (Seine-Saint-Denis), Le Clos d’Aumône, parcelle AB N — N — réf. … | 1 |
| Notice Archéomed - Châlons-en-Champagne (Marne), Château, salle de l’Échiquier, parcelle ZC N — N — réf. … | 1 |
| Notice Archéomed - Thue et Mue (Calvados), Église Saint-Étienne, parcelle ZC N — N-N — réf. … | 1 |
| Notice Archéomed - Sainte-Mère-Église (Manche), ZAC de l’Orée, parcelle OD N — N-N — réf. … | 1 |
| Notice Archéomed - Sainte-Mère-Église (Manche), Lœuilly-le-Bas, parcelle OD N — N — réf. … | 1 |
| Notice Archéomed - Ambérieu-en-Bugey (Ain), Le Clos d’Aumône, parcelle OD N — N — réf. … | 1 |
| Notice Archéomed - Y (Somme), Le Clos d’Aumône, parcelle ZC N — N — réf. … | 1 |
| Notice Archéomed - L'Haÿ-les-Roses (Val-de-Marne), Prieuré Sainte-Foy, parcelle AB N — N-N — réf. … | 1 |
| ATTENTION — LIEN À TÉLÉCHARGER DANS N JOURS, JUSQU’AU N JANVIER N — L'Haÿ-les-Roses (Val-de-Marne), Prieuré Sainte-Foy, parcelle AB N — réf. … | 1 |
| Notice Archéomed - Évreux (Eure), ZAC de l’Orée, parcelle AB N — N — réf. … | 1 |
| Notice Archéomed - Y (Somme), Rue du Four-à-Chaux, parcelle ZC N — N — réf. … | 1 |

## Les figures et leur accessibilité

146 figures gardées en base. Formats déposés : {"exotique":15,"jpeg":81,"pdf":15,"tiff":7,"cmjn":11,"a_part":8,"immense":3,"petite":6}.

### Avis attendus pour chaque cas de texte alternatif

| cas | figures | avis exactement attendus |
| --- | --- | --- |
| description | 15 | 15 |
| bon | 40 | 40 |
| deja_nature | 13 | 13 |
| abrev | 17 | 17 |
| donnees_absentes | 5 | 5 |
| fichier | 7 | 7 |
| long | 11 | 11 |
| image_de | 4 | 4 |
| tres_long | 6 | 6 |
| photo3 | 6 | 6 |
| faux_positif | 7 | 7 |
| legende | 9 | 9 |
| titre | 6 | 6 |

État d’accessibilité des figures : {"ok":67,"a_verifier":79}.

Word joint au courriel de la rédaction : 100 lus, 0 absents. Texte de remplacement (`descr`) : **138 conformes sur 138** attendus.

### Avis « À vérifier » rangés avec les notices, par genre

| avis (réduit) | nombre |
| --- | --- |
| Fig. N : N N × N N pixels, soit N,N × N,N cm à N ppp — sous la norme de N × N cm. Vérifier que la taille d’imp | 107 |
| Fig. N : «…», dans la description de l’image : la synthèse vocale lit mal les abréviations et les chiffres rom | 17 |
| Fig. N : la description de l’image fait N caractères, pour N au plus conseillés dans sa première phrase ; le d | 17 |
| Fig. N : figure de type graphique : son contenu ne se lit pas à l’écoute. Recopiez les données (valeurs, série | 16 |
| Pas d’institution de rattachement pour le nom du co-responsable («…»). | 10 |
| Fig. N : figure de type tableau en image : son contenu ne se lit pas à l’écoute. Recopiez les données (valeurs | 10 |
| Fig. N : la description de l’image reprend le complément de légende ; elle ne le répète pas, elle dit ce qu’on | 9 |
| Pas d’institution de rattachement pour le nom du co-auteur («…»). | 7 |
| Fig. N : la description de l’image «…» est un nom de fichier ; dites plutôt ce qu’on voit. | 7 |
| Fig. N : N N × N pixels, soit N,N × N,N cm à N ppp — sous la norme de N × N cm. Vérifier que la taille d’impre | 7 |
| La fig. N n’est appelée nulle part dans le texte. | 7 |
| Coupé au dépôt, faute de place : le texte alternatif de la fig. N (au-delà de N caractères). La fin manque : l | 6 |
| Fig. N : la description de l’image «…» ne dit pas ce qu’on voit ; décrivez-la en une ou deux phrases. | 6 |
| Fig. N : la description de l’image reprend sa légende, au lieu de dire ce qu’on voit. | 6 |
| Fig. N : N × N pixels, soit N,N × N,N cm à N ppp — sous la norme de N × N cm. Vérifier que la taille d’impress | 6 |
| Fig. N : la description de l’image commence par «…», que le lecteur d’écran annonce déjà. | 4 |
| Le texte appelle la fig. N, mais une figure seulement est jointe. | 4 |
| Le texte appelle la fig. N, mais trois figures seulement sont jointes. | 3 |

### Notices par rubrique

| rubrique | notices |
| --- | --- |
| I. Constructions et habitats civils – Environnement rural et urbain | 15 |
| II. Constructions et habitats ecclésiastiques | 16 |
| III. Constructions et habitats fortifiés | 17 |
| IV. Sépultures et nécropoles | 10 |
| V. Installations artisanales | 13 |
| VI. Archéologie subaquatique | 14 |
| VII. Diverses chroniques | 15 |

Notices encore à ranger sur le faux sDrive : 0.

## Le planificateur

WP-Cron est resté actif pendant les dépôts, comme sur le site : à la fin des dépôts, 0 notices étaient encore en route.
Quatre passages concurrents, 1 tours, 1 s ; restent en route : 0.
Rangement sur le faux sDrive : 0 notices à ranger au départ, 0 à l'arrivée, 1 s ; état : {"le":1798457976,"raison":"ok","rangees":0}.
Événements restant au tableau de WordPress : 13.

## Le fascicule en Métopes 3.1

Liste des notices dans l’administration : HTTP 200 en 0.1 s.

| rubrique | notices | retrouvées | images | taille | par le web (120 s au plus) | en ligne de commande |
| --- | --- | --- | --- | --- | --- | --- |
| I. Constructions et habitats civils – Environnement rural et urbain | 15 | 15 | 23 | 2515 Ko | HTTP 200 en 0.1 s |  |
| II. Constructions et habitats ecclésiastiques | 16 | 16 | 22 | 2771 Ko | HTTP 200 en 0.1 s |  |
| III. Constructions et habitats fortifiés | 17 | 17 | 21 | 2634 Ko | HTTP 200 en 0.1 s |  |
| IV. Sépultures et nécropoles | 10 | 10 | 15 | 1906 Ko | HTTP 200 en 0.1 s |  |
| V. Installations artisanales | 13 | 13 | 19 | 2211 Ko | HTTP 200 en 0.1 s |  |
| VI. Archéologie subaquatique | 14 | 14 | 18 | 2098 Ko | HTTP 200 en 0.1 s |  |
| VII. Diverses chroniques | 15 | 15 | 20 | 2355 Ko | HTTP 200 en 0.1 s |  |

## Le fascicule en Métopes 3.2

Liste des notices dans l’administration : HTTP 200 en 0.1 s.

| rubrique | notices | retrouvées | images | taille | par le web (120 s au plus) | en ligne de commande |
| --- | --- | --- | --- | --- | --- | --- |
| I. Constructions et habitats civils – Environnement rural et urbain | 15 | 15 | 23 | 2519 Ko | HTTP 200 en 0.1 s |  |
| II. Constructions et habitats ecclésiastiques | 16 | 16 | 22 | 2775 Ko | HTTP 200 en 0.1 s |  |
| III. Constructions et habitats fortifiés | 17 | 17 | 21 | 2638 Ko | HTTP 200 en 0.1 s |  |
| IV. Sépultures et nécropoles | 10 | 10 | 15 | 1910 Ko | HTTP 200 en 0.1 s |  |
| V. Installations artisanales | 13 | 13 | 19 | 2215 Ko | HTTP 200 en 0.1 s |  |
| VI. Archéologie subaquatique | 14 | 14 | 18 | 2103 Ko | HTTP 200 en 0.1 s |  |
| VII. Diverses chroniques | 15 | 15 | 20 | 2359 Ko | HTTP 200 en 0.1 s |  |

## L'export du numéro sur le faux sDrive

Durée : 90 s ; export encore en cours : non. Pas manqués : 0.

- I. Constructions et habitats civils – Environnement rural et urbain : ok, 49 fichiers, 23 figures, 0 avis au lisez-moi
- II. Constructions et habitats ecclésiastiques : ok, 47 fichiers, 22 figures, 1 avis au lisez-moi
- III. Constructions et habitats fortifiés : ok, 45 fichiers, 21 figures, 0 avis au lisez-moi
- IV. Sépultures et nécropoles : ok, 33 fichiers, 15 figures, 2 avis au lisez-moi
- V. Installations artisanales : ok, 41 fichiers, 19 figures, 3 avis au lisez-moi
- VI. Archéologie subaquatique : ok, 39 fichiers, 18 figures, 1 avis au lisez-moi
- VII. Diverses chroniques : ok, 43 fichiers, 20 figures, 1 avis au lisez-moi

## Aucun courriel sorti

- courriels interceptés par « pre_wp_mail » : 231 ;
- passés par « sendmail » malgré tout : 0 ;
- paquets vers un port SMTP (tous rejetés) : 0 ;
- serveur SMTP à l'écoute sur la machine : 0.

## Le journal de WordPress

- erreurs fatales PHP : 0 ; avertissements : 7 ; notices : 0 ; obsolescences : 0 ; erreurs de la base : 0.

Messages les plus fréquents (nombres remplacés) :

       1848 Notice Archeomed: plafond global de dépôts atteint.
          5 PHP Warning:  wp_update_plugins(): Une erreur imprévue s’est produite. Il pourrait y avoir un problème avec WordPress.org ou la configuration de ce serveur. Si vous continuez à rencontrer ce problème, veuillez vous rendr
          2 Notice Archeomed: requête de N octets vidée par post_max_size.
          2 Notice Archeomed: honeypot triggered.
          1 PHP Warning:  wp_version_check(): Une erreur imprévue s’est produite. Il pourrait y avoir un problème avec WordPress.org ou la configuration de ce serveur. Si vous continuez à rencontrer ce problème, veuillez vous rendre
          1 PHP Warning:  wp_update_themes(): Une erreur imprévue s’est produite. Il pourrait y avoir un problème avec WordPress.org ou la configuration de ce serveur. Si vous continuez à rencontrer ce problème, veuillez vous rendre

## Le serveur web

Réponses par code :    3016 [200]:     978 [302]: 

          1 [3970] [Mon Dec 28 11:31:56 2026] PHP Warning:  POST Content-Length of 73587098 bytes exceeds the limit of 67108864 bytes in Unknown on line 0
          1 [3967] [Mon Dec 28 11:31:55 2026] PHP Warning:  POST Content-Length of 73590410 bytes exceeds the limit of 67108864 bytes in Unknown on line 0

## La place occupée

| dossier | taille |
| --- | --- |
| wp-content/uploads | 17M |
| temporaire du plugin | 4.0K |
| faux sDrive | 382M |
| le site entier | 170M |
| dont uploads : témoins à part (8 fichiers) | 0 Mo |
| dont uploads : aperçus (138 fichiers) | 16 Mo |
| dont uploads : autres (2 fichiers) | 0 Mo |
| base de données | 18 Mo |

Le quota réel est de 2 Go. La mesure ci-dessus est prise après le rangement sur sDrive et l'export.

