/**
 * Site behaviours (ported 1:1 from the original single-page site).
 * Every piece looks for its elements and quietly does nothing if a page
 * doesn't have them, so any page built from any mix of blocks works.
 */

const reducedMotion = (): boolean =>
  typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Needle sways lightly with scroll: scrolling sets a small lean that fades away,
// and a soft spring follows it, so the needle drifts and eases back to rest.
(function needleSway() {
  const w = document.querySelector<SVGGElement>('.dial .wobble');
  const dial = document.querySelector('.dial');
  if (!w || !dial || !window.requestAnimationFrame || reducedMotion()) return;
  let angle = 0, vel = 0, lean = 0, lastY = window.scrollY, lastT = 0, raf = 0, visible = true;
  const PER_PX = 0.025, MAX_LEAN = 3.5, FADE = 0.93, STIFF = 0.035, DAMP = 0.06;
  if ('IntersectionObserver' in window) {
    new IntersectionObserver((e) => { visible = e[0].isIntersecting; }).observe(dial);
  }
  function step(t: number) {
    const dt = lastT ? Math.min((t - lastT) / 16.67, 3) : 1;
    lastT = t;
    lean *= Math.pow(FADE, dt);
    vel += (STIFF * (lean - angle) - DAMP * vel) * dt;
    angle += vel * dt;
    if (Math.abs(angle) < 0.01 && Math.abs(vel) < 0.005 && Math.abs(lean) < 0.01) {
      angle = vel = lean = 0; lastT = 0; raf = 0;
      w!.style.transform = '';
      return;
    }
    w!.style.transform = 'rotate(' + angle.toFixed(3) + 'deg)';
    raf = requestAnimationFrame(step);
  }
  window.addEventListener('scroll', () => {
    const y = window.scrollY, dy = y - lastY;
    lastY = y;
    if (!visible) return;
    lean = Math.max(-MAX_LEAN, Math.min(MAX_LEAN, lean + dy * PER_PX));
    if (!raf) raf = requestAnimationFrame(step);
  }, { passive: true });
})();

// Nav: slide out when scrolling down the page, slide back in when scrolling up
(function hideOnScroll() {
  const h = document.querySelector<HTMLElement>('.site-header');
  if (!h) return;
  let lastY = window.scrollY, ticking = false;
  function update() {
    const y = window.scrollY, dy = y - lastY;
    ticking = false;
    if (Math.abs(dy) < 6) return;          // ignore tiny jitter
    if (dy > 0 && y > h!.offsetHeight) h!.classList.add('is-hidden');
    else if (dy < 0) h!.classList.remove('is-hidden');
    lastY = y;
  }
  window.addEventListener('scroll', () => {
    if (!ticking) { ticking = true; requestAnimationFrame(update); }
  }, { passive: true });
})();

// On-scroll reveal for the text below the hero: each block rises 18px and fades in slowly, once; siblings staggered
(function scrollReveal() {
  if (!('IntersectionObserver' in window) || reducedMotion()) return;
  const groups = [
    '.section .split > h2',
    '.section .prose > *',
    '.framework-head', '.strengths > li',
    '.work .steps',
    '.person',
    '.why .split > div > *',
    '.essays > li',
    '.contact .split > div > .lead', '.contact .contact-form', '.contact .addr',
    '.cta-band .split > div > *',
  ];
  const els: HTMLElement[] = [];
  groups.forEach((sel) => {
    document.querySelectorAll<HTMLElement>(sel).forEach((el) => {
      if (el.closest('.hero') || el.classList.contains('sr') || !el.parentElement) return;
      const sibs = Array.prototype.filter.call(el.parentElement.children, (c: Element) => c.matches(sel)) as Element[];
      el.style.setProperty('--sr-d', Math.min(sibs.indexOf(el), 5) * (sel === '.essays > li' ? 70 : 130) + 'ms');
      el.classList.add('sr'); els.push(el);
    });
  });
  document.documentElement.classList.add('sr-ready');
  const io = new IntersectionObserver((entries) => {
    entries.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
  }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });
  els.forEach((el) => io.observe(el));
})();

// Process steps: highlight one step at a time, left to right, then loop (continuous refinement).
// Each step's segment fills toward the next marker; after the last step the end marker lights, then it restarts.
// Hover or keyboard focus on a step holds the highlight there; runs only while the list is on screen.
document.querySelectorAll<HTMLOListElement>('.steps').forEach((ol) => {
  if (reducedMotion()) return;
  const steps = Array.prototype.slice.call(ol.children) as HTMLElement[];
  if (!steps.length) return;
  const DUR = 4200, END = 1100;
  let i = -1, t: ReturnType<typeof setTimeout> | undefined, visible = false, held = false;
  ol.classList.add('is-cycling');
  ol.style.setProperty('--step-dur', DUR + 'ms');
  function show(n: number) {
    ol.classList.remove('end-lit');
    steps.forEach((s) => s.classList.remove('is-active'));
    void ol.offsetWidth;                       // restart the segment fill
    steps[n].classList.add('is-active');
    i = n;
  }
  function advance() {
    clearTimeout(t);
    if (held || !visible) return;
    if (i < steps.length - 1) { show(i + 1); t = setTimeout(advance, DUR); }
    else if (!ol.classList.contains('end-lit')) { ol.classList.add('end-lit'); t = setTimeout(advance, END); }
    else { i = -1; advance(); }
  }
  steps.forEach((s, k) => {
    s.addEventListener('mouseenter', () => { held = true; clearTimeout(t); ol.classList.add('is-paused'); show(k); });
    s.addEventListener('mouseleave', () => { held = false; ol.classList.remove('is-paused'); show(k); clearTimeout(t); t = setTimeout(advance, DUR); });
  });
  ol.addEventListener('focusin', (e) => {
    const k = steps.indexOf((e.target as Element).closest('.step') as HTMLElement);
    if (k > -1) { held = true; clearTimeout(t); ol.classList.add('is-paused'); show(k); }
  });
  ol.addEventListener('focusout', () => { held = false; ol.classList.remove('is-paused'); clearTimeout(t); t = setTimeout(advance, DUR); });
  show(0);
  if ('IntersectionObserver' in window) {
    new IntersectionObserver((e) => {
      const was = visible; visible = e[0].isIntersecting;
      if (visible && !was) { clearTimeout(t); show(i < 0 ? 0 : i); t = setTimeout(advance, DUR); }
      if (!visible) clearTimeout(t);
    }, { threshold: 0.35 }).observe(ol);
  } else { visible = true; t = setTimeout(advance, DUR); }
});

// Team bios on phones: first paragraph, then "See more"
document.querySelectorAll<HTMLElement>('.team .person').forEach((person) => {
  const bios = person.querySelectorAll<HTMLElement>('.bio');
  if (bios.length < 2) return;
  const name = person.querySelector('h3')?.textContent ?? '';
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'bio-more';
  btn.textContent = 'See more';
  btn.setAttribute('aria-label', 'See more about ' + name);
  btn.setAttribute('aria-expanded', 'false');
  bios[0].insertAdjacentElement('afterend', btn);
  person.classList.add('is-collapsed');
  btn.addEventListener('click', () => {
    person.classList.remove('is-collapsed');
    btn.setAttribute('aria-expanded', 'true');
    bios[1].setAttribute('tabindex', '-1');
    bios[1].focus({ preventScroll: true });
  });
});

// Inquiry form → /api/contact → WordPress (saved under Contact, emailed to the notify list)
document.querySelectorAll<HTMLFormElement>('form.contact-form').forEach((form) => {
  const status = form.querySelector<HTMLElement>('.status');
  const button = form.querySelector<HTMLButtonElement>('button[type="submit"]');
  const email = form.dataset.email ?? '';
  const say = (msg: string) => { if (status) status.textContent = msg; };
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(form);
    const name = String(fd.get('name') ?? '').trim();
    const from = String(fd.get('email') ?? '').trim();
    const message = String(fd.get('message') ?? '').trim();
    if (!name || !from || !message) {
      say('Please add your name, email, and a short note.');
      (form.querySelector<HTMLElement>(!name ? '[name="name"]' : !from ? '[name="email"]' : '[name="message"]'))?.focus();
      return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(from)) {
      say('Please check your email address.');
      form.querySelector<HTMLElement>('[name="email"]')?.focus();
      return;
    }
    if (button) button.disabled = true;
    say('Sending…');
    try {
      const res = await fetch('/api/contact', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ name, email: from, message, _company: String(fd.get('_company') ?? ''), page: location.pathname }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) throw new Error(data.error || String(res.status));
      form.reset();
      // GA4 key event for a successful inquiry (no-op where GA isn't loaded).
      const w = window as unknown as { gtag?: (...args: unknown[]) => void };
      w.gtag?.('event', 'generate_lead', { form_id: form.id || 'inquiry', page_path: location.pathname });
      say('Thank you. Your note is on its way, and we’ll be in touch soon.');
    } catch {
      say(email ? `Sorry, that didn’t go through. Please email us at ${email}.` : 'Sorry, that didn’t go through. Please try again.');
    } finally {
      if (button) button.disabled = false;
    }
  });
});
