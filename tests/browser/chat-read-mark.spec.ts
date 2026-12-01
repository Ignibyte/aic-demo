import { expect, test, type Page, type Route } from '@playwright/test';
import { collectFormErrors } from './support/forms';
import { literal, sql } from './support/inventory';
import { csrfToken, fetchInPage } from './support/photos';
import { EVENTS, carFor, chatsOf, dock, insertMember, lines, readStream, removeChatLooks, startChat } from './support/chat';

test.beforeEach(() => removeChatLooks());
test.afterEach(() => removeChatLooks());

const READ = '/chat/read';
const isRead = (url: URL): boolean => url.pathname === READ;

// Adds a member's message to the chat as the app would: the next seq, `last_seq` raised.
function reply(chatId: number, memberId: string, text: string): void {
    sql(
        'INSERT INTO chat_messages (chat_id, seq, side, staff_id, body, created_at) '
            + `SELECT ${chatId}, last_seq + 1, 'staff', ${literal(memberId)}, ${literal(text)}, now() FROM chats WHERE id = ${chatId}`,
    );
    sql(`UPDATE chats SET last_seq = last_seq + 1 WHERE id = ${chatId}`);
}

// Posts the read from the page itself, as the dock does, with `chatShown` in its signals; gives the status.
async function postRead(page: Page, shown: number): Promise<number> {
    const answer = await fetchInPage(page, READ, {
        method: 'POST',
        headers: { 'Tessera-Signals': JSON.stringify({ chatUnread: 0, chatTyping: false, chatShown: shown }) },
        fields: { aic_csrf: await csrfToken(page), aic_website: '' },
    });

    return answer.status;
}

// The signals a fresh read of the visitor's stream from `lastEventId` gives.
async function streamSignals(page: Page, lastEventId: string): Promise<Record<string, unknown>> {
    const events = await readStream(page, EVENTS, lastEventId, 1);
    expect(events.map((event) => event.event)).toEqual(['tessera-patch-signals']);

    return JSON.parse(events[0].signals) as Record<string, unknown>;
}

test('a read the dock sent before a reply landed leaves that reply unread, however late it reaches the server', async ({ page }) => {
    test.setTimeout(90_000);
    const errors = collectFormErrors(page);
    const ann = insertMember('Mark Ann');
    const car = carFor(ann);
    await startChat(page, car, { name: 'Chat Look Mark', email: '', message: 'One' });
    const [chat] = chatsOf('Chat Look Mark');
    await expect(dock(page)).toHaveAttribute('open', '');
    await expect.poll(() => chatsOf('Chat Look Mark')[0].visitorSeen).toBe(1);

    // Closed, the dock posts no read. Every read from here waits in the look until it lets it go, as Tessera's queue can
    // hold one behind another write.
    await page.locator('#chat-dock-summary').click();
    await expect(dock(page)).not.toHaveAttribute('open');
    const held: Route[] = [];
    await page.route(isRead, (route) => {
        held.push(route);
    });

    // Opening the dock posts the read with the seq its log shows, 1; it is held, and the dock closes again. A read the
    // start posted and Tessera still held would be held here too, and names 1 as well.
    await page.locator('#chat-dock-summary').click();
    await expect(dock(page)).toHaveAttribute('open', '');
    await expect.poll(() => held.length).toBeGreaterThan(0);
    await page.locator('#chat-dock-summary').click();
    await expect(dock(page)).not.toHaveAttribute('open');
    const shown = held.map((route) => (JSON.parse(route.request().headers()['tessera-signals'] ?? '{}') as { chatShown?: number }).chatShown);
    expect(shown.every((seq) => seq === 1)).toBe(true);

    // Ann's reply lands in the closed dock and raises the badge; only then does the held read reach the server.
    reply(chat.id, ann.id, 'Two');
    await expect(lines(page)).toHaveText(['One', 'Two'], { timeout: 10_000 });
    await expect(page.locator('#chat-unread')).toHaveText('1', { timeout: 10_000 });
    const answers = held.map((route) => route.request().response());
    for (const route of held) {
        await route.continue();
    }
    await page.unroute(isRead);
    for (const answer of await Promise.all(answers)) {
        expect(answer?.status()).toBe(204);
    }

    // The late read marked what the dock had shown, not the chat's newest: "Two" is still unread.
    expect(chatsOf('Chat Look Mark')[0]).toMatchObject({ lastSeq: 2, visitorSeen: 1 });
    expect(await streamSignals(page, '2')).toEqual({ chatTyping: false, chatUnread: 1 });
    await expect(page.locator('#chat-unread')).toHaveText('1');

    // Opening the dock reads "Two": the read names seq 2, and the badge goes.
    await page.locator('#chat-dock-summary').click();
    await expect(dock(page)).toHaveAttribute('open', '');
    await expect.poll(() => chatsOf('Chat Look Mark')[0].visitorSeen, { timeout: 10_000 }).toBe(2);
    await expect(page.locator('#chat-unread')).toBeHidden({ timeout: 10_000 });
    expect(errors).toEqual([]);
});

test('a read marks no further than the chat\'s newest seq, never back from a higher mark, and nothing without a seq', async ({ page }) => {
    test.setTimeout(60_000);
    const errors = collectFormErrors(page);
    const ann = insertMember('Mark Bo');
    const car = carFor(ann);
    await startChat(page, car, { name: 'Chat Look Floor', email: '', message: 'One' });
    const [chat] = chatsOf('Chat Look Floor');
    await expect.poll(() => chatsOf('Chat Look Floor')[0].visitorSeen).toBe(1);

    // Closed, the dock posts nothing, so only the look's own reads move the mark.
    await page.locator('#chat-dock-summary').click();
    await expect(dock(page)).not.toHaveAttribute('open');
    reply(chat.id, ann.id, 'Two');
    await expect(lines(page)).toHaveText(['One', 'Two'], { timeout: 10_000 });

    // A seq past the newest marks up to the newest.
    expect(await postRead(page, 99)).toBe(204);
    expect(chatsOf('Chat Look Floor')[0]).toMatchObject({ lastSeq: 2, visitorSeen: 2 });

    // A lower seq, as a late read would carry, leaves the higher mark.
    expect(await postRead(page, 1)).toBe(204);
    expect(chatsOf('Chat Look Floor')[0].visitorSeen).toBe(2);

    // A read naming no seq writes nothing: a third message stays unread.
    reply(chat.id, ann.id, 'Three');
    expect(await postRead(page, 0)).toBe(204);
    const bare = await fetchInPage(page, READ, { method: 'POST', fields: { aic_csrf: await csrfToken(page), aic_website: '' } });
    expect(bare.status).toBe(204);
    expect(chatsOf('Chat Look Floor')[0]).toMatchObject({ lastSeq: 3, visitorSeen: 2 });
    expect(await streamSignals(page, '3')).toEqual({ chatTyping: false, chatUnread: 1 });
    expect(errors).toEqual([]);
});
