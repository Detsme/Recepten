// Shows notifications and opens the right page when tapped. Keeps no copy of any page.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('push', (e) => {
  let m = {};
  try {
    m = e.data.json();
  } catch {}
  const toon = self.registration.showNotification(m.titel || 'Recepten beheer', {
    body: m.tekst || 'Er staat iets voor je klaar.',
    tag: m.pagina || 'beheer', // a newer one about the same page replaces the older one
    renotify: true,
    icon: '/beheer/icoon.png',
    data: m.pagina || '',
  });
  const teller = 'setAppBadge' in navigator && m.aantal ? navigator.setAppBadge(m.aantal).catch(() => {}) : null;
  e.waitUntil(Promise.all([toon, teller]));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL(e.notification.data ? '?p=' + e.notification.data : './', self.registration.scope).href;
  e.waitUntil(
    self.clients.matchAll({ type: 'window' }).then(async (open) => {
      // Never leave a page where somebody may be typing: only reuse one that shows this very address.
      const zelfde = open.find((c) => c.url === url);
      return zelfde ? zelfde.focus() : self.clients.openWindow(url);
    }),
  );
});
