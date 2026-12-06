<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use Bitrix\Sale\Order;

/**
 * An internal note of a manager in an order ("Комментарий менеджера", the COMMENTS field): a new line is
 * added under the earlier ones with the date and the author, nothing is overwritten. The buyer does not
 * see it and gets no letter. A preview unless dry_run=false; undo takes the line away again.
 *
 * Behind both order switches: reading orders (allow_orders) and changing them (allow_order_manage), because
 * saving the order runs the order events of the shop like any other change of an order. The undo step is
 * signed with a key of the site: it puts back only the comment this module replaced. The earlier comment
 * travels in the step sealed with that key (UndoService::seal), and the comment it replaces only as a
 * hash: neither is readable outside the site.
 */
class OrderCommentService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_LINE = 1000;
    private const MAX_TOTAL = 20000;

    private static function checkAccess(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_orders', 'N') !== 'Y') {
            throw new SystemException(
                'Access to orders is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        if (Option::get(self::MODULE_ID, 'allow_order_manage', 'N') !== 'Y') {
            throw new SystemException(
                'Changing orders (notes, paid mark, tracking number, shipping, cancelling, new orders and their goods) is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        if (!Loader::includeModule('sale')) {
            throw new SystemException('Module sale (online store) is not installed.');
        }
    }

    /** What the tag of the undo step covers: the order, the comment it puts back and the one it replaces. */
    private static function restoreTag(int $orderId, string $comment, string $expectedHash): array
    {
        return [$orderId, UndoService::secretHash($comment), $expectedHash];
    }

    private static function load($id): Order
    {
        $orderId = (int)$id;
        $order = $orderId > 0 ? Order::load($orderId) : null;
        if (!$order) {
            throw new SystemException("Order #{$orderId} not found.");
        }

        return $order;
    }

    private static function text($value): string
    {
        if (!is_string($value)) {
            throw new SystemException("'text' must be text.");
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        if ($value === '') {
            throw new SystemException("'text' is empty.");
        }
        if (mb_strlen($value) > self::MAX_LINE) {
            throw new SystemException("'text' is longer than " . self::MAX_LINE . ' characters.');
        }
        if (preg_match('/[<>]/', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new SystemException("'text': no HTML or control characters, plain text only.");
        }

        return $value;
    }

    public static function addComment(array $params): array
    {
        self::checkAccess();
        $order = self::load($params['order_id'] ?? 0);
        $orderId = (int)$order->getId();
        $text = self::text($params['text'] ?? null);
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;

        $old = (string)$order->getField('COMMENTS');
        $line = date('d.m.Y H:i') . ', ассистент: ' . $text;
        $new = $old === '' ? $line : rtrim($old) . "\n" . $line;
        if (mb_strlen($new) > self::MAX_TOTAL) {
            throw new SystemException('The manager comment of this order is already ' . mb_strlen($old) . ' characters long: shorten it in the order card first.');
        }
        // contacts in the comment are masked as in get_order; the full text stays only in the sealed undo step
        $mask = CustomerService::maskContacts();
        $show = static fn(string $v): string => ($mask && $v !== '') ? FormService::maskText($v) : $v;
        $result = [
            'order_id' => $orderId,
            'account_number' => (string)$order->getField('ACCOUNT_NUMBER'),
            'comment_was' => $show($old),
            'comment_will_be' => $show($new),
            'added_line' => $line,
            'note' => 'An internal note: the buyer does not see it and gets no e-mail.',
        ];
        if ($dry) {
            return $result + ['dry_run' => true];
        }
        // sealed before anything is saved: a site that cannot seal changes nothing
        $box = UndoService::seal($old);
        $expectedHash = UndoService::secretHash($new);

        $r = $order->setField('COMMENTS', $new);
        if ($r instanceof \Bitrix\Main\Result && !$r->isSuccess()) {
            throw new SystemException('Bitrix refused the change, nothing is saved: ' . implode('; ', $r->getErrorMessages()));
        }
        $saved = $order->save();
        if (!$saved->isSuccess()) {
            throw new SystemException('Failed to save the order: ' . implode('; ', $saved->getErrorMessages()));
        }

        return $result + [
            'dry_run' => false,
            'message' => "The note is added to order #{$orderId}.",
            'undo' => UndoService::make(
                [['action' => 'restore_order_comment', 'params' => [
                    'order_id' => $orderId, 'comment_box' => $box, 'expected_hash' => $expectedHash,
                    'tag' => UndoService::tag('restore_order_comment', self::restoreTag($orderId, $old, $expectedHash)),
                ]]],
                ["order_comment:{$orderId}"]
            ),
        ];
    }

    /** Undo: put the earlier comment back, only if nobody changed it after the note was added. */
    public static function restoreComment(array $params): array
    {
        self::checkAccess();
        $order = self::load($params['order_id'] ?? 0);
        $orderId = (int)$order->getId();
        $expectedHash = $params['expected_hash'] ?? null;
        if (!is_string($expectedHash) || !preg_match('~^[0-9a-f]{64}$~', $expectedHash) || !is_string($params['comment_box'] ?? null)) {
            throw new SystemException("'comment_box' and 'expected_hash' of the undo step are required.");
        }
        if (strlen($params['comment_box']) > self::MAX_TOTAL * 6) {
            throw new SystemException('The comment is too long.');
        }
        $comment = UndoService::open($params['comment_box']);
        // only a comment this module replaced comes back: no other text can be written this way
        UndoService::assertTag('restore_order_comment', self::restoreTag($orderId, $comment, $expectedHash), $params['tag'] ?? null);
        $current = (string)$order->getField('COMMENTS');
        if ($current === $comment) {
            return ['order_id' => $orderId, 'message' => 'The comment already is as it was.'];
        }
        if (!hash_equals($expectedHash, UndoService::secretHash($current))) {
            throw new SystemException('The manager comment of this order was changed after the note was added: nothing is taken back, edit it in the order card.');
        }
        $order->setField('COMMENTS', $comment);
        $saved = $order->save();
        if (!$saved->isSuccess()) {
            throw new SystemException('Failed to save the order: ' . implode('; ', $saved->getErrorMessages()));
        }

        return ['order_id' => $orderId, 'message' => "The note is taken out of order #{$orderId}."];
    }
}
