#!/usr/bin/env bash
# L'export de toutes les rubriques sur le faux sDrive (dossier Métopes avec
# ses images), trois passages à la fois. Depuis le répertoire de WordPress.
set -u
D="$1"
debut=$(date +%s)
wp eval '$p = json_decode( file_get_contents( "'"$D"'/plan.json" ), true ); foreach ( $p["rubriques"] as $r ) { echo $r, " : ", Notice_Archeomed_Export::demander( $r ), "\n"; }'
for tour in $(seq 1 600); do
  for k in 1 2 3; do
    wp eval 'Notice_Archeomed_Export::en_tache();' > /tmp/exporter-$k.log 2>&1 &
  done
  wait
  ETAT=$(wp eval '$t = Notice_Archeomed_Export::travail(); echo null === $t ? "aucun" : $t["rubrique"] . " — " . $t["etape"] . ( empty( $t["raison"] ) ? "" : " — essai " . (int) $t["essais"] . " : " . $t["raison"] );')
  case "$ETAT" in
    *" — essai "*)
      echo "pas manqué : $ETAT" | tee -a /tmp/export-manques.log
      wp eval '$t = get_option( Notice_Archeomed_Export::TRAVAIL ); if ( is_array( $t ) ) { unset( $t["apres"] ); update_option( Notice_Archeomed_Export::TRAVAIL, $t, false ); }'
      ;;
  esac
  [ $((tour % 10)) = 0 ] && echo "tour $tour : $ETAT"
  [ "$(wp eval 'echo Notice_Archeomed_Export::en_cours() ? 1 : 0;')" = "0" ] && break
  [ $(( $(date +%s) - debut )) -gt 2400 ] && break
done
{
  echo "## L'export du numéro sur le faux sDrive"
  echo
  echo "Durée : $(( $(date +%s) - debut )) s ; export encore en cours : $(wp eval 'echo Notice_Archeomed_Export::en_cours() ? "oui" : "non";'). Pas manqués : $(wc -l < /tmp/export-manques.log 2>/dev/null || echo 0)."
  [ -f /tmp/export-manques.log ] && sort /tmp/export-manques.log | uniq -c | head -10 | sed 's/^/    /'
  echo
  wp eval '$m = Notice_Archeomed_Export::manifestes(); $n = Notice_Archeomed_Export::numero(); foreach ( (array) ( isset( $m[ $n ] ) ? $m[ $n ] : array() ) as $r => $x ) { echo "- ", $r, " : ", isset( $x["issue"] ) ? $x["issue"] : "?", ", ", count( (array) ( isset( $x["fichiers"] ) ? $x["fichiers"] : array() ) ), " fichiers, ", (int) ( isset( $x["figures"] ) ? $x["figures"] : 0 ), " figures, ", (int) ( isset( $x["avis"] ) ? $x["avis"] : 0 ), " avis au lisez-moi\n"; }'
  echo
} > "$D/export.md"
cat "$D/export.md"
mkdir -p "$D/rendu/export"
find "/tmp/sdrive/Revue AM/AM99" -path '*/style/*.docx' -exec cp {} "$D/rendu/export/" \; 2>/dev/null
find "/tmp/sdrive/Revue AM/AM99" -name 'lisez-moi_*.txt' -exec cp {} "$D/rendu/export/" \; 2>/dev/null
true
