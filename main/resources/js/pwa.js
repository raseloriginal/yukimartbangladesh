// Lets a phone install the website (needs https, or localhost).
const worker = document.querySelector('meta[name=worker]')?.content;
if (worker && 'serviceWorker' in navigator) navigator.serviceWorker.register(worker).catch(() => {});
