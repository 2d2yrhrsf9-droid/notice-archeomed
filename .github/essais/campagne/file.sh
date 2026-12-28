#!/usr/bin/env bash
# La file : des passages concurrents du planificateur jusqu'à ce que plus
# rien n'attende, puis le rangement sur le faux sDrive. Depuis le répertoire
# de WordPress. Écrit les durées dans $1/file.md.
set -u
D="$1"
reste() {
  wp eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = \"na_notice\" AND m.meta_key = \"_na_etat\" AND m.meta_value IN (\"en_attente\",\"en_cours\")" );'
}
debut=$(date +%s)
AVANT=$(reste)
echo "Notices encore en route à la fin des dépôts : $AVANT"
tour=0
while [ $(( $(date +%s) - debut )) -lt 3600 ]; do
  tour=$((tour+1))
  for k in 1 2 3 4; do
    ( wp cron event run --due-now; wp cron event run na_relancer_les_notices ) > /tmp/cron-$tour-$k.log 2>&1 &
  done
  wait
  R=$(reste)
  echo "tour $tour : $R notices encore en route ($(( $(date +%s) - debut )) s)"
  [ "$R" = "0" ] && break
  sleep 5
done
file_s=$(( $(date +%s) - debut ))
R=$(reste)
r_debut=$(date +%s)
RA=$(wp eval 'echo Notice_Archeomed_Rangement::en_attente();')
while [ $(( $(date +%s) - r_debut )) -lt 2400 ]; do
  for k in 1 2 3; do
    wp eval 'Notice_Archeomed_Rangement::en_tache();' > /tmp/ranger-$k.log 2>&1 &
  done
  wait
  N=$(wp eval 'echo Notice_Archeomed_Rangement::en_attente();')
  echo "rangement : $N notices à ranger"
  [ "$N" = "0" ] && break
  sleep 1
done
N=$(wp eval 'echo Notice_Archeomed_Rangement::en_attente();')
{
  echo "## Le planificateur"
  echo
  echo "WP-Cron est resté actif pendant les dépôts, comme sur le site : à la fin des dépôts, $AVANT notices étaient encore en route."
  echo "Quatre passages concurrents, $tour tours, ${file_s} s ; restent en route : $R."
  echo "Rangement sur le faux sDrive : $RA notices à ranger au départ, $N à l'arrivée, $(( $(date +%s) - r_debut )) s ; état : $(wp option get na_sdrive_etat --format=json 2>/dev/null)."
  echo "Événements restant au tableau de WordPress : $(wp cron event list --format=count 2>/dev/null)."
  echo
} > "$D/file.md"
cat "$D/file.md"
