// Navigation en cascade du live timing : saison > Grand Prix > session.
// Changer la saison recharge la liste des Grands Prix, changer de Grand Prix
// recharge ses sessions (via api/). Le bouton « Afficher » valide le choix.
// Sans JS, le formulaire GET fonctionne seul (le serveur corrige les choix incohérents).
(function () {
  const form = document.querySelector('[data-session-picker]');
  if (!form) return;

  const selYear    = form.querySelector('[data-picker="year"]');
  const selMeeting = form.querySelector('[data-picker="meeting"]');
  const selSession = form.querySelector('[data-picker="session"]');
  if (!selYear || !selMeeting || !selSession) return;

  const jour = new Intl.DateTimeFormat('fr-FR', {
    weekday: 'short', day: 'numeric', month: 'short', timeZone: 'Europe/Paris',
  });

  async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const json = await res.json();
    if (!res.ok || json.error) throw new Error(json.error || 'Erreur réseau');
    return json.data;
  }

  // Remplace les options d'une liste (textContent : aucune injection HTML possible)
  function remplir(select, items, valeur, libelle, choisi) {
    select.replaceChildren(...items.map((item) => {
      const o = document.createElement('option');
      o.value = String(valeur(item));
      o.textContent = libelle(item);
      return o;
    }));
    if (choisi !== undefined && choisi !== null) select.value = String(choisi);
  }

  function occupe(select, oui) {
    select.disabled = oui;
    select.setAttribute('aria-busy', oui ? 'true' : 'false');
  }

  // Le dernier élément déjà commencé, sinon le premier
  function dernierCommence(items, champDate) {
    const maintenant = Date.now();
    const commences = items.filter((i) => i[champDate] && Date.parse(i[champDate]) <= maintenant);
    return (commences.length ? commences[commences.length - 1] : items[0]) || null;
  }

  async function chargerSessions() {
    occupe(selSession, true);
    try {
      const data = await getJson('api/meeting.php?meeting_key=' + encodeURIComponent(selMeeting.value));
      const sessions = data.sessions || [];
      const maintenues = sessions.filter((s) => !s.is_cancelled);
      const defaut = dernierCommence(maintenues, 'date_start');
      remplir(selSession, sessions, (s) => s.session_key,
        (s) => s.session_name + ', ' + jour.format(new Date(s.paris_start)) + (s.is_cancelled ? ' (annulée)' : ''),
        defaut ? defaut.session_key : null);
      // Session annulée : visible mais non sélectionnable
      [...selSession.options].forEach((o, i) => { o.disabled = !!sessions[i].is_cancelled; });
    } catch (_) {
      selSession.replaceChildren(); // le serveur choisira la session à l'envoi
    } finally {
      occupe(selSession, false);
    }
  }

  async function chargerGrandsPrix() {
    occupe(selMeeting, true);
    occupe(selSession, true);
    try {
      const meetings = (await getJson('api/meetings.php?year=' + encodeURIComponent(selYear.value)))
        .sort((a, b) => Date.parse(a.weekend_start || 0) - Date.parse(b.weekend_start || 0));
      const defaut = dernierCommence(meetings.filter((m) => !m.is_cancelled), 'weekend_start');
      remplir(selMeeting, meetings, (m) => m.meeting_key,
        (m) => (m.meeting_name || m.country_name) + (m.is_cancelled ? ' (annulé)' : ''),
        defaut ? defaut.meeting_key : null);
      occupe(selMeeting, false);
      await chargerSessions();
    } catch (_) {
      selMeeting.replaceChildren();
      selSession.replaceChildren();
      occupe(selMeeting, false);
      occupe(selSession, false);
    }
  }

  selYear.addEventListener('change', chargerGrandsPrix);
  selMeeting.addEventListener('change', chargerSessions);
})();
