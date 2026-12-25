import test from 'node:test';
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { createApp } from './server.js';

const secret = 'test-secret';
const pass = (channel, seconds = 60) => {
    const body = Buffer.from(JSON.stringify({ channel, until: Date.now() / 1000 + seconds })).toString('base64url');
    return `${body}.${createHmac('sha256', secret).update(body).digest('hex')}`;
};

test('a change reaches only the channel it is for, and nobody without a valid pass or secret', async () => {
    const app = createApp({ secret, origin: 'http://shop' });
    await new Promise((ready) => app.listen(0, '127.0.0.1', ready));
    const url = `http://127.0.0.1:${app.address().port}`;
    const listen = async (channel) => {
        const reply = await fetch(`${url}/events?pass=${pass(channel)}`);
        const got = { text: '' };
        (async () => { for await (const part of reply.body) got.text += Buffer.from(part); })().catch(() => {});
        return got;
    };
    const [one, two] = [await listen('partner.1'), await listen('partner.2')];
    const tell = (token, body) => fetch(`${url}/changed`, { method: 'POST', headers: { Authorization: `Bearer ${token}` }, body });

    assert.equal((await tell('wrong', '{"channels":["partner.1"]}')).status, 403);
    assert.equal((await tell(secret, 'null')).status, 422);
    assert.equal((await tell(secret, '{"channels":["partner.1"]}')).status, 204);
    await new Promise((done) => setTimeout(done, 100));
    assert.match(one.text, /event: changed/);
    assert.doesNotMatch(two.text, /event: changed/);

    for (const bad of [pass('partner.1', -1), `${pass('partner.1')}0`, 'x', '']) {
        assert.equal((await fetch(`${url}/events?pass=${bad}`)).status, 403);
    }
    app.closeAllConnections();
    app.close();
});
