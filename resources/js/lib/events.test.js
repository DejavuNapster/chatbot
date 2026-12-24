import { expect, test } from 'vitest';
import { readEvents } from './events';

function bodyOf(...chunks) {
    return new ReadableStream({
        start(controller) {
            chunks.forEach((chunk) => controller.enqueue(chunk));
            controller.close();
        },
    });
}

async function collect(body) {
    const events = [];

    for await (const event of readEvents(body)) {
        events.push(event);
    }

    return events;
}

const encode = (text) => new TextEncoder().encode(text);

test('membaca beberapa kejadian dalam satu potongan', async () => {
    const body = bodyOf(encode('data: {"type":"started"}\n\ndata: {"type":"done"}\n\n'));

    expect(await collect(body)).toEqual([{ type: 'started' }, { type: 'done' }]);
});

test('menyambung kejadian dan huruf yang terpotong di tengah', async () => {
    const bytes = encode('data: {"type":"text","delta":"é\\n\\n🙂"}\n\n');
    const chunks = Array.from(bytes, (byte) => new Uint8Array([byte]));

    expect(await collect(bodyOf(...chunks))).toEqual([{ type: 'text', delta: 'é\n\n🙂' }]);
});

test('mengabaikan kejadian yang tidak selesai', async () => {
    expect(await collect(bodyOf(encode('data: {"type":"text"')))).toEqual([]);
});
