---
number: 49
title: "A chat read marks only what the dock showed"
type: bug
status: closed
created: 2026-11-30T20:00:00Z
updated: 2026-12-01T01:32:27Z
phase: "docs"
---

`ChatMarks::read()` marks the visitor seen up to the chat's newest seq (`$chat->lastSeq`) at the
moment the server handles the post, not up to the newest message the dock had shown when it sent
the post. Tessera can hold a `/chat/read` post in its queue behind another write, so a read sent
while the dock was open can reach the server after a member's reply has been stored. That reply
is then marked seen though the visitor never saw it, and the dock's unread count stays at 0.

Ticket 48 found it: gate:23's kept `chat-resume.spec.ts` failed twice with `chatUnread` 0 where it
expects 1. The look now answers `/chat/read` itself while the dock is closed, since its subject is
the stream, not the read mark.

- The dock's read post carries the seq of the newest message it shows; the server marks the
  visitor seen up to that seq, never past the chat's newest, and never back from a higher mark.
- A kept look proves it: a read held back until after a reply leaves that reply unread.
- Then `chat-resume.spec.ts` drops its `/chat/read` route and passes as it stood before ticket 48.

Acceptance: `composer run build` and `composer run gate` green (gate:23 included).
