import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';
import LanguageSwitcher from '../components/LanguageSwitcher';
import { t } from '../i18n';
import LanguageSwitcher from '../components/LanguageSwitcher';

gsap.registerPlugin(ScrollTrigger);

/** Parent MPV (not a bus) – simple, believable silhouette. */
function Car() {
  return (
    <svg viewBox="0 0 360 120" role="img" aria-label={t('A white family car')}>
      <ellipse cx="180" cy="108" rx="150" ry="7" fill="rgba(0,0,0,.35)" />
      <path d="M22 84c0-14 6-22 20-26l36-10c14-12 30-22 54-24h46c26 0 48 12 64 28l44 8c14 3 22 12 22 26v6c0 6-4 10-10 10H34c-8 0-12-4-12-10z" fill="#f4f6fb" />
      <path d="M92 50c10-8 24-16 42-18h40v26H84zM186 32h22c18 4 34 14 46 26h-68z" fill="#0f1b33" opacity=".92" />
      <path d="M22 84h316" stroke="#d3d9e6" strokeWidth="2" />
      <rect x="322" y="70" width="14" height="8" rx="3" fill="#ff6b5a" /><rect x="22" y="72" width="10" height="7" rx="3" fill="#ffd36b" />
      {[96, 268].map((x) => <g key={x} className="wheel"><circle cx={x} cy="96" r="19" fill="#0f1b33" /><circle cx={x} cy="96" r="9" fill="#c8d0e0" /><path d={`M${x} 87v18M${x - 9} 96h18`} stroke="#0f1b33" strokeWidth="2" /></g>)}
    </svg>
  );
}

const STEPS = () => [[t('Verify'), t('Parents confirm their ID and phone. Drivers also add licence, insurance and a police check.')], [t('Match'), t('We show verified families at your child’s school, ranked by closeness. Never exact addresses.')], [t('Agree'), t('Join a monthly group, read the agreement and see your cost per child.')], [t('Ride'), t('Follow every journey live. Drop-off needs a code from the collecting adult.')]];
const FAQ = () => [[t('Who can drive?'), t('Parents aged 25 or over with an approved licence, insurance, vehicle and police check, who also have a child in the group. Students never drive.')], [t('Can other families see my address?'), t('No. They only see a rough distance, like “about 2 km”.')], [t('What if the driver cannot drive one day?'), t('The next eligible driver in the group is asked and everyone is notified. Ineligible drivers can never start a trip.')], [t('How is the cost split?'), t('The monthly total is divided equally per child, not per family.')], [t('What happens to my data?'), t('Messages and trip locations are deleted automatically. ID photos are deleted after approval. You can export or delete your data any time.')]];

export default function LandingPage() {
  const root = useRef(null);
  useEffect(() => {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches; if (reduce) return;
    const lenis = new Lenis({ lerp: 0.1 }); lenis.on('scroll', ScrollTrigger.update); const tick = (time) => lenis.raf(time * 1000); gsap.ticker.add(tick); gsap.ticker.lagSmoothing(0);
    const ctx = gsap.context(() => {
      gsap.from('.hero h1, .hero .lead, .hero__cta', { y: 28, opacity: 0, duration: 0.8, stagger: 0.12, ease: 'power3.out' });
      // the car drives across the hero as you scroll, wheels turning – a purposeful "journey" cue
      gsap.fromTo('.hero__car svg', { x: '-22vw' }, { x: '22vw', ease: 'none', scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: 0.6 } });
      gsap.to('.wheel', { rotation: 720, transformOrigin: '50% 50%', ease: 'none', scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: 0.6 } });
      gsap.utils.toArray('.reveal').forEach((el) => gsap.to(el, { opacity: 1, y: 0, duration: 0.7, ease: 'power2.out', scrollTrigger: { trigger: el, start: 'top 85%' } }));
      gsap.fromTo('.route-fill', { scaleX: 0 }, { scaleX: 1, transformOrigin: 'left', ease: 'none', scrollTrigger: { trigger: '#how', start: 'top 70%', end: 'bottom 60%', scrub: true } });
    }, root);
    return () => { ctx.revert(); gsap.ticker.remove(tick); lenis.destroy(); };
  }, []);
  return (
    <div ref={root}>
      <header className="hero">
        <nav className="pill-nav" aria-label={t('Main')}><span className="brand">Ride<b style={{ color: 'var(--coral)' }}>Buddy</b></span><a className="plain" href="#how">{t('How it works')}</a><LanguageSwitcher /><Link className="btn btn--ghost btn--sm" to="/login">{t('Log in')}</Link></nav>
        <div className="hero__body">
          <h1>{t('School runs your family can ')}<em>{t('relax about.')}</em></h1>
          <p className="lead">{t('Share the school run with verified parents who live near you. Every child is followed from pickup to the school gate, and every drop-off needs a code.')}</p>
          <div className="hero__cta"><Link className="btn btn--primary btn--lg" to="/login">{t('Find a ride')}</Link><Link className="btn btn--lg" style={{ background: 'rgba(255,255,255,.12)', color: '#fff' }} to="/login">{t('I can drive')}</Link></div>
        </div>
        <div className="hero__car" aria-hidden="true"><div className="hero__road" /><Car /></div>
      </header>

      <section className="sec" id="safety"><div className="sec__in">
        <h2 className="reveal">{t('Built around safety')}</h2>
        <div className="safe">
          <div className="reveal big">{t('Every adult is checked before they ever carry a child.')}</div>
          <div className="reveal"><h3>{t('Verified adults')}</h3><p className="mute">{t('ID, selfie and phone for everyone. Drivers also need licence, insurance, an approved vehicle, a police check and to be 25 or older.')}</p></div>
          <div className="reveal"><h3>{t('Drop-off codes')}</h3><p className="mute">{t('A child is only marked as dropped off when the collecting adult shows a one-time code to the driver.')}</p></div>
        </div></div></section>

      <section className="sec" id="how" style={{ background: '#fff' }}><div className="sec__in">
        <h2 className="reveal">{t('How it works')}</h2>
        <div style={{ height: 6, background: 'var(--blue-soft)', borderRadius: 3, margin: '0 0 28px' }}><div className="route-fill" style={{ height: '100%', background: 'var(--coral)', borderRadius: 3 }} /></div>
        <ol className="steps" style={{ padding: 0 }}>{STEPS().map(([h, p]) => <li key={h} className="reveal"><h3>{h}</h3><p className="mute">{p}</p></li>)}</ol></div></section>

      <section className="sec"><div className="sec__in" style={{ display: 'grid', gap: 36, gridTemplateColumns: 'repeat(auto-fit,minmax(280px,1fr))' }}>
        <div className="reveal"><h2>{t('Costs split fairly, per child')}</h2><p className="mute">{t('The driver sets one monthly total. Everyone pays the same share for each child, and you see it before you join. An example:')}</p></div>
        <div className="split reveal" aria-label={t('Example cost split')}>
          <div className="bar"><span>{t('Monthly total for the group')}</span><strong>120,000 MMK</strong></div>
          <div className="bar"><span>{t('Children riding')}</span><strong>3</strong></div>
          <div className="bar" style={{ background: 'var(--blue-soft)', borderColor: 'transparent' }}><span>{t('Each child pays')}</span><strong className="blue">40,000 MMK</strong></div>
          <p className="mute small">{t('A family with two children pays for two. A fourth child joining lowers everyone’s share.')}</p></div></div></section>

      <section className="sec sec--dark"><div className="sec__in" style={{ display: 'grid', gap: 36, gridTemplateColumns: 'repeat(auto-fit,minmax(280px,1fr))', alignItems: 'center' }}>
        <div className="reveal"><h2>{t('You always know where they are')}</h2><p className="mute">{t('Live location appears only when the signal is fresh and accurate. If the signal drops we show the last reliable point and say so, never a guess.')}</p></div>
        <div className="reveal" style={{ background: 'rgba(255,255,255,.07)', borderRadius: 24, padding: 24 }}><p className="mute small" style={{ margin: 0 }}>{t('Drop-off code')}</p><div className="code" style={{ color: '#fff' }}>4 8 2 7 1 9</div><p className="mute small" style={{ margin: 0 }}>{t('Changes automatically. Only the parent sees it.')}</p></div></div></section>

      <section className="sec"><div className="sec__in faq"><h2 className="reveal">{t('Questions')}</h2>{FAQ().map(([q, a]) => <details key={q} className="reveal"><summary>{q}</summary><p className="mute">{a}</p></details>)}</div></section>
      <section className="sec" style={{ background: 'var(--blue-soft)', textAlign: 'center' }}><div className="sec__in reveal"><h2>{t('Make tomorrow’s school run easier')}</h2><div className="row" style={{ justifyContent: 'center' }}><Link className="btn btn--primary btn--lg" to="/login">{t('Get started')}</Link></div></div></section>
      <footer className="footer"><div className="sec__in row row--between"><span>© RideBuddy · Yangon</span><span>{t('Safety first. Privacy by design.')}</span></div></footer>
    </div>
  );
}
