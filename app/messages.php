<?php
/*
 * Messages from admins to users. One-way: users read them, they don't reply.
 * Almost all are automated (a fix was held, approved, not approved, removed, published or
 * unpublished by an admin); admins can add a note to any of them, or send a one-off message.
 */

const MESSAGE_KINDS = [
    'held'        => 'Held for review',
    'approved'    => 'Approved',
    'rejected'    => 'Not approved',
    'removed'     => 'Removed',
    'published'   => 'Published',
    'unpublished' => 'Unpublished',
    'note'        => 'Message',
    'comment'     => 'Comment',
];

/** Sends a message. Silently skips a missing recipient, and an admin acting on their own fix. */
function send_message(?int $to, string $kind, string $subject, string $body, ?int $fixId = null, ?int $from = null, ?string $note = null): void
{
    if (!$to || ($from !== null && $to === $from)) {
        return;
    }
    $note = $note !== null ? trim($note) : null;
    db()->prepare('INSERT INTO user_messages (user_id, sender_id, fix_id, kind, subject, body, note) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$to, $from, $fixId, $kind, substr($subject, 0, 200), $body, $note === '' ? null : $note]);
    webhook_message_created($to, (int)db()->lastInsertId()); // push it to the user's webhook, if they have one
}

/** One message with the joined fields message_out() needs, or null. */
function user_message_by_id(int $id): ?array
{
    $st = db()->prepare('SELECT m.*, s.display_name AS sender_name, f.slug AS fix_slug, f.status AS fix_status, f.title AS fix_title
        FROM user_messages m LEFT JOIN users s ON s.id = m.sender_id LEFT JOIN fixes f ON f.id = m.fix_id WHERE m.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** A message as the API and webhooks show it. */
function message_out(array $m): array
{
    return [
        'id' => (int)$m['id'],
        'kind' => $m['kind'],
        'subject' => $m['subject'],
        'body' => $m['body'],
        'note' => $m['note'],
        'from' => $m['sender_id'] ? 'Admin (' . ($m['sender_name'] ?? 'former admin') . ')' : config('site_name'),
        'fix_id' => $m['fix_id'] ? (int)$m['fix_id'] : null,
        'fix_url' => $m['fix_id'] && $m['fix_slug'] ? url(fix_url(['id' => $m['fix_id'], 'slug' => $m['fix_slug']])) : null,
        'fix_status' => $m['fix_status'],
        'read' => $m['read_at'] !== null,
        'created_at' => iso_date($m['created_at']),
    ];
}

function unread_message_count(int $userId): int
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM user_messages WHERE user_id = ? AND read_at IS NULL');
            $st->execute([$userId]);
            $cache[$userId] = (int)$st->fetchColumn();
        } catch (PDOException) {
            $cache[$userId] = 0; // migration not applied yet
        }
    }
    return $cache[$userId];
}

/** Newest first. $sinceId returns only messages newer than that id (for API polling). */
function user_messages(int $userId, int $limit = 100, bool $unreadOnly = false, int $sinceId = 0): array
{
    $st = db()->prepare('SELECT m.*, s.display_name AS sender_name, f.slug AS fix_slug, f.status AS fix_status, f.title AS fix_title
        FROM user_messages m
        LEFT JOIN users s ON s.id = m.sender_id
        LEFT JOIN fixes f ON f.id = m.fix_id
        WHERE m.user_id = ? AND m.id > ?' . ($unreadOnly ? ' AND m.read_at IS NULL' : '') . '
        ORDER BY m.id DESC LIMIT ?');
    $st->execute([$userId, $sinceId, $limit]);
    return $st->fetchAll();
}

function mark_messages_read(int $userId): void
{
    db()->prepare('UPDATE user_messages SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL')->execute([$userId]);
}

/** Marks some of a user's messages read: given ids, or everything up to an id. Returns how many changed. */
function mark_messages_read_where(int $userId, array $ids = [], int $upToId = 0): int
{
    if ($ids) {
        $ids = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, 500);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = db()->prepare("UPDATE user_messages SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL AND id IN ($in)");
        $st->execute([$userId, ...$ids]);
    } else {
        $st = db()->prepare('UPDATE user_messages SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL AND id <= ?');
        $st->execute([$userId, $upToId]);
    }
    return $st->rowCount();
}

/* ---------- the automated messages ---------- */

function msg_fix_held(int $ownerId, int $fixId, string $title, array $terms, string $requested): void
{
    $masked = implode(', ', array_map('mod_mask', $terms));
    send_message($ownerId, 'held', 'Held for review: ' . $title,
        "Your fix \"$title\" contains a word that is often used as a slur ($masked), so it has been held for an admin to review. "
        . "It's hidden until then.\n\n"
        . 'If the word is used innocently (a car "tranny", engine timing "retard", and so on), there is nothing to do: an admin will approve it'
        . ($requested === 'published' ? ' and it will go live.' : '.')
        . "\n\nIf it shouldn't be there, edit the fix to remove it and the hold is lifted straight away.",
        $fixId);
}

function msg_fix_approved(int $ownerId, int $fixId, string $title, bool $published, int $adminId, ?string $note): void
{
    send_message($ownerId, 'approved', 'Approved: ' . $title,
        "An admin reviewed \"$title\" and approved it. "
        . ($published ? "It's now live." : 'You can publish it from My fixes whenever you are ready.'),
        $fixId, $adminId, $note);
}

function msg_fix_rejected(int $ownerId, int $fixId, string $title, array $terms, int $adminId, ?string $note): void
{
    $masked = implode(', ', array_map('mod_mask', $terms));
    send_message($ownerId, 'rejected', 'Not approved: ' . $title,
        "An admin reviewed \"$title\" and didn't approve it, so it stays hidden.\n\n"
        . "To publish it, edit the fix and remove the flagged word ($masked). That lifts the hold, and you can then publish it as normal.",
        $fixId, $adminId, $note);
}

function msg_fix_removed(?int $ownerId, string $title, int $adminId, ?string $note): void
{
    send_message($ownerId, 'removed', 'Removed: ' . $title,
        "An admin deleted your fix \"$title\".", null, $adminId, $note);
}

function msg_fix_status_by_admin(?int $ownerId, int $fixId, string $title, string $status, int $adminId): void
{
    $published = $status === 'published';
    send_message($ownerId, $published ? 'published' : 'unpublished', ($published ? 'Published: ' : 'Unpublished: ') . $title,
        $published
            ? "An admin published your fix \"$title\". It's now live."
            : "An admin unpublished your fix \"$title\". It's hidden from the public and back in your drafts.",
        $fixId, $adminId);
}
