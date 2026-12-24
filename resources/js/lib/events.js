/**
 * Baca Server-Sent Events dari isi respons fetch.
 * EventSource bawaan browser tidak dipakai karena hanya bisa mengirim GET.
 */
export async function* readEvents(body) {
    const reader = body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';

    while (true) {
        const { value, done } = await reader.read();

        if (done) {
            return;
        }

        buffer += decoder.decode(value, { stream: true });

        let end;

        while ((end = buffer.indexOf('\n\n')) !== -1) {
            const block = buffer.slice(0, end);
            buffer = buffer.slice(end + 2);

            if (block.startsWith('data: ')) {
                yield JSON.parse(block.slice('data: '.length));
            }
        }
    }
}
