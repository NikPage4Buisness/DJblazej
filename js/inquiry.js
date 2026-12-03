/* Formularz „Zapytaj o dostępność terminu” (strona główna: sekcja Kontakt, podstrony usług: dół strony).
   - linki i przyciski z adresem #zapytanie przewijają do formularza na tej samej stronie,
   - walidacja przed wysłaniem (te same zasady sprawdza serwer: theme/inc/inquiry.php), komunikaty przy polach,
   - wysyłka bez przeładowania strony na adres z data-endpoint (trasa REST djblazej/v1/inquiry), podziękowanie w miejscu formularza,
   - po udanej wysyłce zdarzenie generate_lead dla Google Tag Managera: tylko nazwa formularza i rodzaj wydarzenia, bez danych osobowych,
   - ochrona przed spamem: ukryte pole-pułapka (website) i czas od otwarcia strony (elapsed), który serwer porównuje z minimum. */
(function () {
  'use strict';

  var form = document.querySelector('[data-inq]');
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* przewinięcie do formularza */
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[href="#zapytanie"]') : null;
    if (!a || !form) return;
    e.preventDefault();
    form.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
    setTimeout(function () { form.focus({ preventScroll: true }); }, reduceMotion ? 0 : 650);
  });

  if (!form) return;

  var opened = Date.now();
  var submitted = false;
  var busy = false;
  var field = function (name) { return form.elements[name]; };
  var unknown = form.querySelector('[data-inq-unknown]');
  var date = field('date');
  var statusEl = form.querySelector('.inq__status');
  var button = form.querySelector('.inq__submit');
  var EMAIL = /^[^\s@<>",;]+@[^\s@<>",;]+\.[^\s@<>",;]{2,}$/;

  /* najwcześniejsza data: dzisiaj (czas lokalny) */
  function today() {
    var d = new Date();
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
  }
  date.min = today();

  /* „Jeszcze nie wiem”: pole daty jest wtedy nieaktywne */
  function syncUnknown() {
    date.disabled = unknown.checked;
    date.required = !unknown.checked;
    if (unknown.checked) { date.value = ''; }
    if (submitted) { validate(); }
  }
  unknown.addEventListener('change', syncUnknown);

  function errEl(name) { return document.getElementById('inq-' + name + '-err'); }

  function setError(name, message) {
    var el = errEl(name);
    var input = field(name);
    if (el) {
      el.textContent = message || '';
      el.hidden = !message;
    }
    if (input && input.setAttribute) {
      if (message) { input.setAttribute('aria-invalid', 'true'); } else { input.removeAttribute('aria-invalid'); }
    }
  }

  /* zwraca listę błędów { pole: komunikat }; pole „contact” to brak i e-maila, i telefonu */
  function check() {
    var errors = {};
    var name = field('name').value.trim();
    var email = field('email').value.trim();
    var phone = field('phone').value.trim();
    var guests = field('guests').value.trim();
    var digits = phone.replace(/\D/g, '');
    if (!name) { errors.name = 'Podaj imię.'; }
    if (!email && !phone) { errors.contact = 'Podaj e-mail albo numer telefonu.'; }
    if (email && !EMAIL.test(email)) { errors.email = 'Sprawdź adres e-mail.'; }
    if (phone && (!/^[0-9 +()\-./]+$/.test(phone) || digits.length < 9 || digits.length > 15)) { errors.phone = 'Sprawdź numer telefonu.'; }
    if (!unknown.checked) {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(date.value)) { errors.date = 'Wybierz datę albo zaznacz „Jeszcze nie wiem”.'; }
      else if (date.value < today()) { errors.date = 'Ta data już minęła.'; }
    }
    if (!field('type').value) { errors.type = 'Wybierz rodzaj wydarzenia.'; }
    if (guests && (!/^\d+$/.test(guests) || +guests < 1 || +guests > 5000)) { errors.guests = 'Podaj liczbę gości (od 1 do 5000).'; }
    if (field('guests').validity && field('guests').validity.badInput) { errors.guests = 'Podaj liczbę gości (od 1 do 5000).'; }
    if (!field('consent').checked) { errors.consent = 'Zaznacz zgodę, żebyśmy mogli odpowiedzieć.'; }
    return errors;
  }

  /* pokazuje błędy przy polach; zwraca pierwsze pole z błędem (albo null) */
  function show(errors) {
    var order = ['name', 'email', 'phone', 'date', 'type', 'guests', 'consent'];
    var first = null;
    order.forEach(function (n) {
      var msg = errors[n] || '';
      if (n === 'email' && !msg && errors.contact) { msg = errors.contact; }
      setError(n, msg);
      if (n === 'phone' && !msg && errors.contact) { field('phone').setAttribute('aria-invalid', 'true'); }
      if ((msg || (n === 'phone' && errors.contact)) && !first) { first = field(n); }
    });
    return first;
  }

  function validate() { return show(check()); }

  /* po pierwszej próbie wysłania błędy znikają od razu po poprawieniu pola */
  form.addEventListener('input', function () { if (submitted) { validate(); } });
  form.addEventListener('change', function () { if (submitted) { validate(); } });

  function setStatus(content, isError) {
    statusEl.classList.toggle('is-error', !!isError);
    statusEl.textContent = '';
    if (typeof content === 'string') { statusEl.textContent = content; } else if (content) { statusEl.appendChild(content); }
  }

  /* komunikat z e-mailem i telefonem, gdy wysyłka się nie uda */
  function fallback(lead) {
    var frag = document.createDocumentFragment();
    var mail = document.createElement('a');
    var tel = document.createElement('a');
    mail.href = 'mailto:info@biurkowski.pl';
    mail.textContent = 'info@biurkowski.pl';
    tel.href = 'tel:+48502169499';
    tel.textContent = '+48 502 169 499';
    frag.appendChild(document.createTextNode(lead + ' Napisz na '));
    frag.appendChild(mail);
    frag.appendChild(document.createTextNode(' albo zadzwoń: '));
    frag.appendChild(tel);
    frag.appendChild(document.createTextNode('.'));
    return frag;
  }

  function done(type) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ event: 'generate_lead', form_name: 'zapytanie_o_termin', event_type: type });
    form.reset();
    form.classList.add('is-done');
    var box = form.querySelector('.inq__done');
    box.hidden = false;
    var title = box.querySelector('.inq__done-title');
    var top = form.getBoundingClientRect().top;
    if (top < 0 || top > window.innerHeight * 0.6) { form.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' }); }
    title.focus({ preventScroll: true });
  }

  function busyState(on) {
    busy = on;
    button.disabled = on;
    form.setAttribute('aria-busy', on ? 'true' : 'false');
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy) return;
    submitted = true;
    var first = validate();
    if (first) {
      setStatus('Popraw zaznaczone pola.', true);
      first.focus();
      return;
    }
    var endpoint = form.getAttribute('data-endpoint');
    if (!endpoint) {
      setStatus(fallback('Formularz działa na stronie djblazej.pl, w tym podglądzie nie wysyła zapytań.'), true);
      return;
    }

    var data = {
      name: field('name').value.trim(),
      email: field('email').value.trim(),
      phone: field('phone').value.trim(),
      date: unknown.checked ? '' : date.value,
      date_unknown: unknown.checked,
      type: field('type').value,
      place: field('place').value.trim(),
      guests: field('guests').value.trim(),
      message: field('message').value.trim(),
      consent: field('consent').checked,
      website: field('website').value,
      page: location.pathname,
      elapsed: Date.now() - opened
    };

    busyState(true);
    setStatus('Wysyłanie…');
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(data),
      credentials: 'same-origin'
    })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, body: j || {} }; });
      })
      .then(function (res) {
        busyState(false);
        if (res.ok && res.body.ok) {
          setStatus('');
          done(data.type);
          return;
        }
        var errors = res.body.data && res.body.data.errors;
        if (errors && typeof errors === 'object') {
          var bad = show(errors);
          setStatus(res.body.message || 'Popraw zaznaczone pola.', true);
          if (bad) { bad.focus(); }
          return;
        }
        if (res.body.message && res.body.code !== 'bb_inquiry_mail') {
          setStatus(res.body.message, true);
          return;
        }
        setStatus(fallback('Nie udało się wysłać zapytania.'), true);
      })
      .catch(function () {
        busyState(false);
        setStatus(fallback('Nie udało się połączyć z serwerem.'), true);
      });
  });
})();
