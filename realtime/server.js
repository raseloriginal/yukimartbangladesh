// Tells open screens that something changed. It holds no data and never touches money:
// PHP says which channels changed, and the browsers load their page again from PHP.
import { createServer } from 'node:http';
import { createHmac, timingSafeEqual } from 'node:crypto';

const same = (a, b) => {
    const [x, y] = [Buffer.from(a), Buffer.from(b)];
    return x.length === y.length && timingSafeEqual(x, y);
};

/** The channel a signed pass allows, or null. PHP makes the pass (app/Services/Live.php). */
export function channelOf(pass, secret, now = Date.now()) {
    const [body, mark] = String(pass).split('.');
    if (!body || !mark || !same(mark, createHmac('sha256', secret).update(body).digest('hex'))) return null;
    const { channel, until } = JSON.parse(Buffer.from(body, 'base64url'));
    return until * 1000 > now ? channel : null;
}

export function createApp({ secret, origin }) {
    const listeners = new Map(); // channel => open replies

    const events = (request, reply, url) => {
        const channel = channelOf(url.searchParams.get('pass'), secret);
        reply.setHeader('Access-Control-Allow-Origin', origin);
        if (!channel) return reply.writeHead(403).end();
        reply.writeHead(200, { 'Content-Type': 'text/event-stream', 'Cache-Control': 'no-store', 'X-Accel-Buffering': 'no' });
        reply.write('retry: 5000\n\n');
        const group = listeners.get(channel) ?? listeners.set(channel, new Set()).get(channel);
        group.add(reply);
        request.on('close', () => {
            group.delete(reply);
            if (!group.size && listeners.get(channel) === group) listeners.delete(channel);
        });
    };

    const changed = async (request, reply) => {
        if (!same(request.headers.authorization ?? '', `Bearer ${secret}`)) return reply.writeHead(403).end();
        let body = '';
        for await (const part of request) {
            body += part;
            if (body.length > 10000) return reply.writeHead(413).end();
        }
        let channels;
        try {
            ({ channels } = JSON.parse(body));
        } catch { /* answered below */ }
        if (!Array.isArray(channels)) return reply.writeHead(422).end();
        channels.forEach((channel) => listeners.get(channel)?.forEach((open) => open.write('event: changed\ndata: 1\n\n')));
        reply.writeHead(204).end();
    };

    const beat = setInterval(() => listeners.forEach((group) => group.forEach((open) => open.write(': still here\n\n'))), 25000);

    const server = createServer((request, reply) => {
        const url = new URL(request.url, 'http://x');
        if (request.method === 'GET' && url.pathname === '/events') return events(request, reply, url);
        if (request.method === 'POST' && url.pathname === '/changed') return changed(request, reply);
        reply.writeHead(404).end();
    });
    server.on('close', () => clearInterval(beat));

    return server;
}

if (process.argv[1] === import.meta.filename) {
    const { PORT = 6001, HOST = '127.0.0.1', APP_URL, REALTIME_SECRET } = process.env;
    if (!REALTIME_SECRET || !APP_URL) {
        console.error('Fill in APP_URL and REALTIME_SECRET in realtime/.env');
        process.exit(1);
    }
    createApp({ secret: REALTIME_SECRET, origin: new URL(APP_URL).origin }).listen(PORT, HOST, () => console.log(`Realtime service on ${HOST}:${PORT}`));
}
