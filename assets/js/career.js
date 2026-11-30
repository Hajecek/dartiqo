// Dartiqo Career – průvodce založením a akce na dashboardu. Stav vždy počítá server.
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const csrf = () => $('meta[name="csrf-token"]')?.content || '';
  const newKey = () => (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2)).replace(/[^A-Za-z0-9_-]/g, '');

  async function send(url, body, key) {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf(), 'Idempotency-Key': key },
      body: JSON.stringify(body || {}),
    });
    let data = {};
    try { data = await res.json(); } catch { data = { ok: false, message: 'Server neodpověděl. Zkus to znovu.' }; }
    return { status: res.status, ...data };
  }

  function showError(root, message, fields) {
    const box = $('[data-form-error]', root);
    if (!box) return;
    const details = fields ? Object.values(fields).filter(Boolean) : [];
    box.textContent = [message, ...details].join(' ');
    box.classList.remove('hidden');
    box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  // ───────── průvodce ─────────
  const form = $('[data-career-create]');
  if (form) {
    const steps = $$('[data-step]', form);
    const labels = $$('[data-step-label]');
    const back = $('[data-wizard-back]', form);
    const next = $('[data-wizard-next]', form);
    const submit = $('[data-wizard-submit]', form);
    const custom = $('[data-custom]', form);
    const key = newKey();
    let step = 0;
    const show = (i) => {
      step = i;
      steps.forEach((s, n) => { s.hidden = n !== i; });
      labels.forEach((l, n) => { l.classList.toggle('current', n === i); l.classList.toggle('done', n < i); });
      back.style.visibility = i === 0 ? 'hidden' : 'visible';
      next.hidden = i === steps.length - 1;
      submit.hidden = i !== steps.length - 1;
      $('input, select', steps[i])?.focus({ preventScroll: true });
    };
    const valid = () => {
      for (const el of $$('input, select', steps[step])) {
        if (!el.checkValidity()) { el.reportValidity(); return false; }
      }
      return true;
    };
    next.onclick = () => { if (valid()) show(step + 1); };
    back.onclick = () => show(Math.max(0, step - 1));
    const syncCustom = () => { custom.hidden = form.elements.ability_mode.value !== 'custom'; };
    $$('[name="ability_mode"]', form).forEach((r) => r.addEventListener('change', syncCustom));
    syncCustom();
    show(0);

    form.onsubmit = async (e) => {
      e.preventDefault();
      if (!valid()) return;
      const body = {};
      for (const [name, value] of new FormData(form)) {
        const m = name.match(/^(\w+)\[(\w+)\]$/);
        if (m) { (body[m[1]] ||= {})[m[2]] = value === '' ? null : Number(value); } else if (value !== '') body[name] = value;
      }
      const payload = { ...body };
      if (payload.birth_date) payload.age = undefined;
      if (payload.ability_mode !== 'custom') payload.custom = undefined;
      submit.disabled = true;
      submit.textContent = 'Zakládám kariéru…';
      const res = await send(form.action, payload, key);
      if (res.ok) { location.href = res.redirect; return; }
      submit.disabled = false;
      submit.textContent = 'Vytvořit kariéru';
      showError(form.parentElement, res.message || 'Kariéru se nepodařilo vytvořit.', res.fields);
      const first = res.fields && Object.keys(res.fields)[0];
      const field = first && form.elements[first.includes('.') ? first.replace('.', '[') + ']' : first];
      if (field) {
        const owner = steps.findIndex((s) => s.contains(field.length ? field[0] : field));
        if (owner >= 0) show(owner);
      }
    };
  }

  // ───────── dashboard ─────────
  const root = $('[data-career-base]');
  if (!root) return;
  const base = root.dataset.careerBase;
  let busy = false;

  async function act(path, body, button) {
    if (busy) return;
    busy = true;
    const buttons = $$('button', root);
    buttons.forEach((b) => { b.dataset.wasDisabled = b.disabled ? '1' : ''; b.disabled = true; });
    if (button) button.setAttribute('aria-busy', 'true');
    const res = await send(base + path, { expected_version: Number(root.dataset.version), ...body }, newKey());
    if (res.ok) {
      if (res.redirect) { location.href = res.redirect; return; }
      location.reload();
      return;
    }
    if (res.error === 'version_conflict' || res.error === 'decision_pending' || res.error === 'not_awaiting') {
      showError(root, res.message);
      setTimeout(() => location.reload(), 1200);
      return;
    }
    busy = false;
    buttons.forEach((b) => { b.disabled = b.dataset.wasDisabled === '1'; });
    if (button) button.removeAttribute('aria-busy');
    showError(root, res.message || 'Akce se nepovedla.', res.fields);
  }

  $$('[data-advance]', root).forEach((b) => { b.onclick = () => act('/advance', { mode: b.dataset.advance }, b); });
  const until = $('[data-advance-until]', root);
  if (until) until.onsubmit = (e) => { e.preventDefault(); act('/advance', { mode: 'until', until: until.elements.until.value }, $('button', until)); };
  const decision = $('[data-decision]', root);
  if (decision) {
    $$('[data-choice]', decision).forEach((b) => { b.onclick = () => act('/events/' + decision.dataset.decision + '/decide', { choice: b.dataset.choice }, b); });
  }
  // Trénink a další formuláře: data-action-form="/cesta" pošle pole formuláře
  $$('[data-action-form]', root).forEach((f) => {
    f.onsubmit = (e) => {
      e.preventDefault();
      act(f.dataset.actionForm, Object.fromEntries(new FormData(f)), $('button[type="submit"]', f));
    };
  });
  $$('[data-equipment]', root).forEach((b) => { b.onclick = () => act('/equipment', { item: b.dataset.equipment }, b); });
  $$('[data-sponsor]', root).forEach((b) => { b.onclick = () => act('/sponsors/' + b.dataset.sponsor, { choice: b.dataset.choiceValue }, b); });
  // „Přihlásit“ v kalendáři = rozhodnutí o právě čekající registraci
  $$('[data-register]', root).forEach((b) => { b.onclick = () => act('/events/' + b.dataset.register + '/decide', { choice: 'register' }, b); });
  const rename = $('[data-rename]', root);
  if (rename) rename.onsubmit = (e) => { e.preventDefault(); act('/rename', { name: rename.elements.name.value }, $('button', rename)); };
  const remove = $('[data-delete]', root);
  if (remove) remove.onclick = () => { if (confirm('Smazat tuhle kariéru? Zmizí ze seznamu uložených her.')) act('/delete', {}, remove); };

  // Hraje se i na jiném zařízení? Po návratu na kartu načti novější stav.
  document.addEventListener('visibilitychange', async () => {
    if (document.visibilityState !== 'visible' || busy) return;
    try {
      const res = await fetch(base + '/state', { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
      const data = await res.json();
      if (data.ok && data.state.career.state_version !== Number(root.dataset.version)) location.reload();
    } catch { /* offline – zůstane poslední stav */ }
  });
})();
