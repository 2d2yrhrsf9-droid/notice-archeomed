# Formulaire des notices d’archéologie médiévale

Plugin WordPress du formulaire de soumission des notices d'opération pour la
Chronique d'*Archéologie médiévale*. Le code du plugin est dans
`notice-archeomed/` ; sa documentation d'usage y est restée, c'est elle
qu'on lit pour installer et régler.

## Vérifier avant d'installer

```sh
./verifier-la-syntaxe notice-archeomed/*.php
```

Il n'y a pas de PHP sur le poste où ce plugin s'écrit : « php -l » n'est pas
jouable. Ce contrôle ne le remplace pas — il attrape l'accolade ou
l'apostrophe restée ouverte, rien de plus. **Un passage vert ne dispense pas
d'installer sur un site d'essai avant la production.**

## Vérifier les styles après un changement de gabarit

```sh
./verifier-les-styles
```

Rapproche ce que le code applique et ce que les gabarits livrés contiennent,
version par version : `modele-metopes.docx` pour Métopes 3.1,
`modele-metopes-3.2.docx` pour la 3.2 — chacun avec les titres d'origine de
sa version —, et le RTF de repli, commun aux deux. À passer chaque fois qu'on
remplace un gabarit : un style disparu ne provoque aucune erreur, le
paragraphe sort simplement en Normal. Il vérifie aussi que le gabarit 3.2
reste un document ordinaire, sans macro ni ruban.

S'il trouve un dossier `reference/` portant un fichier de stylage, il le
compare aussi à celui-ci, pour la 3.1 seulement : la référence a été produite
en 3.1. Sans ce dossier, il travaille avec les gabarits seuls ; la variable
`NA_REFERENCE` désigne un fichier de stylage rangé ailleurs.

## Refaire le gabarit de la 3.2

```sh
python3 -I ./fabriquer-le-modele-3.2 chemin/vers/Commons-publishing-Metopes.dotm
```

Métopes livre sa feuille 3.2 en modèle Word à macros (`.dotm`). Le script en
tire `notice-archeomed/modele-metopes-3.2.docx` : il ôte le projet VBA, le
ruban et le rattachement au modèle, déclare le paquet comme un document
ordinaire, vide le corps en gardant la mise en page, neutralise les
propriétés du document, et reporte les quinze styles que la revue emploie et
que la 3.2 n'a pas, avec leurs dépendances. Il échoue plutôt que d'écrire un
gabarit douteux : collision de noms, référence pendante, trace de macro. Le
fichier produit est identique d'un lancement à l'autre. Le script reste hors
de l'archive d'installation ; lancez-le hors du dossier du `.dotm`, qu'il lit
sans jamais l'exécuter, puis `./verifier-les-styles`.

## Fabriquer l'archive d'installation

```sh
./empaqueter
```

Écrit `notice-archeomed.zip` à la racine, prêt pour
« Extensions ▸ Ajouter ▸ Téléverser une extension ».
