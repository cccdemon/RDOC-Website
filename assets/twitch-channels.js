// assets/twitch-channels.js — Raumdock
// Fuellt die Kanalliste in #twitch: Profilbild, Live-Status, Top-Clip.
// Der Clip laedt erst beim Aufklappen. Ohne Aufklappen geht keine
// Anfrage an clips.twitch.tv.

// Twitch blockt einen Embed, wenn parent nicht zum Host der Seite passt.
// Der Host kommt darum zur Laufzeit dazu, sonst bricht jede Adresse ausser
// raumdock.org und localhost.
function twitchParents() {
  const hosts = ['raumdock.org', 'localhost'];
  const here = location.hostname;
  if (here && hosts.indexOf(here) === -1) hosts.push(here);
  return hosts.map((h) => `parent=${encodeURIComponent(h)}`).join('&');
}

// Der grosse Player steht fest im HTML und kennt nur die zwei Standardhosts.
// Auf jeder anderen Adresse bekommt er den laufenden Host nachgereicht.
function fixPlayerParent() {
  const frame = document.querySelector('#twitch .frame iframe');
  const here = location.hostname;
  if (!frame || !here || here === 'raumdock.org' || here === 'localhost') return;
  try {
    const url = new URL(frame.src);
    url.searchParams.append('parent', here);
    frame.src = url.toString();
  } catch (error) {
    // Kaputte URL: der Player bleibt wie er ist.
  }
}

async function loadTwitchChannels() {
  fixPlayerParent();

  const rows = Array.from(document.querySelectorAll('#twitch details.ch[data-login]'));
  if (!rows.length) return;

  rows.forEach(bindClipToggle);

  const qs = rows.map((row) => `logins[]=${encodeURIComponent(row.dataset.login)}`).join('&');
  let channels = {};
  let live = [];
  try {
    const res = await fetch(`/api/twitch-channels.php?${qs}`, { cache: 'no-store' });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const data = await res.json();
    channels = data && data.channels ? data.channels : {};
    live = data && Array.isArray(data.live) ? data.live : [];
  } catch (error) {
    // Kein Ersatzinhalt. Die Zeile bleibt als reiner Kanal-Link stehen.
    rows.forEach((row) => { row.dataset.state = 'error'; });
    return;
  }

  rows.forEach((row) => {
    const login = row.dataset.login;
    const info = channels[login] || null;
    row.dataset.state = 'ready';
    if (info && info.clip && info.clip.slug) row.dataset.clip = info.clip.slug;
    if (info && info.clip && info.clip.title) row.dataset.clipTitle = info.clip.title;

    // Twitch schreibt den Namen selbst. Die Zeile uebernimmt diese Schreibweise.
    const nm = row.querySelector('summary .nm');
    if (nm && info && info.name) nm.textContent = info.name;

    if (info && info.avatar) setAvatar(row, info.avatar, info.name || login);
    setStatus(row, live.indexOf(login) !== -1);

    // Panel, das schon offen ist, sofort nachziehen.
    if (row.open) fillClip(row);
  });
}

function setAvatar(row, url, name) {
  const slot = row.querySelector('summary .av');
  if (!slot || !/^https:\/\//.test(url)) return;
  const img = document.createElement('img');
  img.src = url;
  img.alt = '';
  img.loading = 'lazy';
  img.decoding = 'async';
  img.referrerPolicy = 'no-referrer';
  // Blockt ein Adblocker den Twitch-CDN, bleibt die leere Graphite-Fläche
  // stehen. Kein Ersatzbild.
  img.addEventListener('error', () => img.remove());
  slot.textContent = '';
  slot.appendChild(img);
  slot.title = name;
}

function setStatus(row, isLive) {
  const pill = row.querySelector('summary .st');
  if (!pill) return;
  // Der Zustand steht als Wort da. Farbe allein traegt hier keine Bedeutung.
  pill.textContent = isLive ? 'Live' : 'Offline';
  pill.classList.toggle('is-live', isLive);
  pill.classList.toggle('is-off', !isLive);
}

function bindClipToggle(row) {
  row.addEventListener('toggle', () => {
    if (row.open) fillClip(row);
  });
}

function fillClip(row) {
  const slot = row.querySelector('.clip');
  if (!slot || slot.dataset.done === '1') return;

  const state = row.dataset.state;
  if (!state) { setClipNote(slot, 'Clip wird geladen.'); return; }

  slot.dataset.done = '1';
  if (state === 'error') { setClipNote(slot, 'Clip konnte nicht geladen werden.'); return; }

  const slug = row.dataset.clip;
  if (!slug) { setClipNote(slot, 'Kein öffentlicher Clip vorhanden.'); return; }

  const frame = document.createElement('iframe');
  frame.src = `https://clips.twitch.tv/embed?clip=${encodeURIComponent(slug)}&${twitchParents()}&autoplay=false`;
  frame.title = `Clip von ${row.dataset.login}`;
  frame.allowFullscreen = true;
  frame.loading = 'lazy';
  frame.referrerPolicy = 'strict-origin-when-cross-origin';

  slot.textContent = '';
  slot.classList.add('has');
  slot.appendChild(frame);

  const title = row.dataset.clipTitle;
  if (title) {
    const cap = document.createElement('span');
    cap.className = 'cap';
    cap.textContent = title;
    slot.appendChild(cap);
  }
}

function setClipNote(slot, text) {
  slot.classList.remove('has');
  slot.textContent = '';
  const p = document.createElement('p');
  p.className = 'empty';
  p.textContent = text;
  slot.appendChild(p);
}

document.addEventListener('DOMContentLoaded', loadTwitchChannels);
