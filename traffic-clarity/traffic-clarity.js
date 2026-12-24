/* Traffic Clarity: local fixed-category page signals, no persistent browser storage. */
(() => {
  'use strict';
  const cfg = window.hgTrafficClarity;
  if (!cfg || navigator.globalPrivacyControl === true ||
      navigator.doNotTrack === '1' || window.doNotTrack === '1' ||
      navigator.webdriver === true) return;
  let endpoint;
  try { endpoint = new URL(cfg.endpoint, window.location.href); }
  catch (_) { return; }
  if (endpoint.origin !== window.location.origin) return;
  // Only send a bounded category, never raw URLs, campaign names or referrers.
  const source = () => {
    const query = new URLSearchParams(window.location.search);
    const medium = (query.get('utm_medium') || '').slice(0,80).toLowerCase();
    const tag = (query.get('utm_source') || '').slice(0,80).toLowerCase();
    if (query.has('gclid') || query.has('msclkid') || ['cpc','ppc','paid','paidsearch','paid-search','paid_social','paid-social','display','cpm'].includes(medium)) return 'paid';
    if (['email','newsletter','e-mail'].includes(medium)) return 'email';
    if (['ai','llm','chatbot'].includes(medium) || ['chatgpt','perplexity','claude','gemini','copilot'].includes(tag)) return 'ai';
    if (['social','social-media','social_media','organic-social'].includes(medium)) return 'social';
    if (['organic','search','organic-search'].includes(medium)) return 'search';
    if (!document.referrer) return 'direct';
    let host;
    try { host = new URL(document.referrer).hostname.toLowerCase(); }
    catch (_) { return 'other'; }
    if (host === window.location.hostname.toLowerCase()) return 'internal';
    const matches = domains => domains.some(domain => host === domain || host.endsWith('.' + domain));
    if (matches(['chatgpt.com','openai.com','claude.ai','perplexity.ai','gemini.google.com','copilot.microsoft.com','poe.com','deepseek.com','grok.com'])) return 'ai';
    if (matches(['google.com','google.co.uk','google.ca','google.de','google.fr','google.com.au','google.co.in','bing.com','duckduckgo.com','search.yahoo.com','yandex.com','ecosia.org','brave.com','baidu.com','startpage.com'])) return 'search';
    if (matches(['facebook.com','instagram.com','linkedin.com','reddit.com','pinterest.com','tiktok.com','x.com','twitter.com','t.co','youtube.com','threads.net','bsky.app'])) return 'social';
    return 'other';
  };
  const category = source();
  const sent = new Set();
  function record(metric) {
    if (sent.has(metric)) return;
    sent.add(metric);
    try {
      fetch(endpoint.href, {
        method: 'POST', credentials: 'same-origin', referrerPolicy: 'no-referrer',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({metric, source:category}), keepalive:true, cache:'no-store'
      }).catch(() => {});
    } catch (_) {}
  }
  function visible() {
    if (document.visibilityState === 'visible') record('browser');
  }
  visible();
  document.addEventListener('visibilitychange', visible);
  function engage(event) {
    if (event.isTrusted && document.visibilityState === 'visible') {
      record('browser');
      record('engaged');
    }
  }
  for (const name of ['pointerdown','keydown','touchstart']) {
    document.addEventListener(name,engage,{capture:true,passive:true});
  }
  document.addEventListener('click',event => {
    if (!event.isTrusted || document.visibilityState !== 'visible') return;
    engage(event);
    if (cfg.goals && event.target instanceof Element && event.target.closest('.traffic-clarity-goal')) record('goal');
  },{capture:true,passive:true});
})();
