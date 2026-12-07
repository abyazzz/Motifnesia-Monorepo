import { createServer } from 'node:http';

const webhookPath = '/api/v1/payments/midtrans/notification';
const webhook = new URL(webhookPath, 'http://127.0.0.1:8000');
const maxBodySize = 64 * 1024;

const server = createServer({ requestTimeout: 15_000 }, async (request, response) => {
    if (request.url !== webhookPath) {
        response.writeHead(404).end();
        return;
    }

    if (request.method !== 'POST') {
        response.writeHead(405, { Allow: 'POST' }).end();
        return;
    }

    const contentType = request.headers['content-type']?.split(';')[0].trim().toLowerCase();
    if (contentType !== 'application/json') {
        response.writeHead(415).end();
        return;
    }

    try {
        const chunks = [];
        let size = 0;

        for await (const chunk of request.iterator({ destroyOnReturn: false })) {
            size += chunk.length;
            if (size > maxBodySize) {
                response.writeHead(413, { Connection: 'close' }).end();
                return;
            }
            chunks.push(chunk);
        }

        const result = await fetch(webhook, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: Buffer.concat(chunks),
            redirect: 'manual',
            signal: AbortSignal.timeout(12_000),
        });
        await result.body?.cancel();
        console.log(`${new Date().toISOString()} Midtrans webhook ${result.status}`);
        response.writeHead(result.status).end();
    } catch {
        console.error(`${new Date().toISOString()} Server MotifNesia tidak dapat dihubungi`);
        response.writeHead(502).end();
    }
});

server.listen(8093, '127.0.0.1', () => {
    console.log(`Proxy webhook aktif di http://127.0.0.1:8093${webhookPath}`);
});
