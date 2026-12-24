(() => {
  "use strict";
  const privateSignal = () => navigator.globalPrivacyControl === true || navigator.doNotTrack === "1" || window.doNotTrack === "1";
  if (privateSignal()) return;
  document.querySelectorAll(".hg-alm-link").forEach(container => {
    const link = container.querySelector("a");
    const consent = container.querySelector(".hg-alm-consent");
    const checkbox = consent?.querySelector("input");
    if (!link || !checkbox || !consent) return;
    try {
      const endpoint = new URL(consent.dataset.hgAlmEndpoint, location.href);
      if (endpoint.origin !== location.origin) return;
      const id = container.dataset.hgAlmId;
      if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/.test(id)) return;
      consent.hidden = false;
      checkbox.checked = false;
      link.addEventListener("click", event => {
        if (!event.isTrusted || !checkbox.checked || privateSignal()) return;
        try {
          fetch(endpoint.href, {method:"POST", headers:{"Content-Type":"application/json"},
            body:JSON.stringify({id,consent:true}), credentials:"omit", referrerPolicy:"no-referrer",
            keepalive:true, redirect:"error", cache:"no-store"}).catch(() => {});
        } catch (_) {}
      });
    } catch (_) {}
  });
})();
