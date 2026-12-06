<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

/**
 * Mailing drafts. Two modules send mailings on Bitrix sites, and each is used when installed:
 *   - "Подписка, рассылки" (subscribe): rubrics with their subscribers, issues (CPosting);
 *   - "Email-маркетинг" (sender): campaigns, segments of recipients and letters.
 *
 * The assistant lists the audiences and prepares a DRAFT: subject and HTML text for chosen
 * rubrics or segments. It never sends, plans or tests a mailing: the owner opens the draft in the
 * administrative part and sends it there. Undo deletes the draft while it is still a draft.
 * Closed by default (option allow_mailings).
 */
class MailingService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_HTML = 200000;
    private const MAX_SUBJECT = 255;
    private const MAX_TARGETS = 20;

    private static function gate(): array
    {
        if (Option::get(self::MODULE_ID, 'allow_mailings', 'N') !== 'Y') {
            throw new SystemException(
                'Mailing drafts are disabled. The site administrator can enable them in the settings of the yurich.bxmcp module (tab "Access", "Mailing drafts").'
            );
        }
        $mods = [];
        if (Loader::includeModule('subscribe')) {
            $mods[] = 'subscribe';
        }
        if (Loader::includeModule('sender')) {
            $mods[] = 'sender';
        }
        if (!$mods) {
            throw new SystemException('Neither the "Subscription, mailings" (subscribe) nor the "Email marketing" (sender) module is installed: there is nothing to prepare a mailing in.');
        }

        return $mods;
    }

    private static function date($value): ?string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i');
        }
        $ts = $value ? MakeTimeStamp((string)$value) : false;

        return $ts ? date('Y-m-d H:i', $ts) : null;
    }

    // ----- reading ------------------------------------------------------------------------

    /** Rubrics with subscribers, campaigns and segments with recipients, the latest issues and letters. */
    public static function listMailings(array $params = []): array
    {
        $mods = self::gate();
        $out = ['modules' => $mods];
        if (in_array('subscribe', $mods, true)) {
            $rubrics = [];
            $res = \CRubric::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], []);
            while ($r = $res->Fetch()) {
                $rubrics[] = [
                    'rubric_id' => (int)$r['ID'],
                    'name' => (string)$r['NAME'],
                    'site' => (string)$r['LID'],
                    'active' => $r['ACTIVE'] === 'Y',
                    'shown_to_visitors' => ($r['VISIBLE'] ?? 'Y') === 'Y',
                    'subscribers' => self::rubricSubscribers((int)$r['ID']),
                    'from' => trim((string)($r['FROM_FIELD'] ?? '')) ?: null,
                ];
            }
            $issues = [];
            $res = (new \CPosting())->GetList(['ID' => 'DESC'], [], ['ID', 'SUBJECT', 'STATUS', 'DATE_SENT', 'TIMESTAMP_X'], ['nTopCount' => 10]);
            while (($p = $res->Fetch()) && count($issues) < 10) {
                $issues[] = [
                    'draft_id' => (int)$p['ID'],
                    'subject' => (string)$p['SUBJECT'],
                    'status' => self::postingStatus((string)$p['STATUS']),
                    'sent' => self::date($p['DATE_SENT'] ?? null),
                    'changed' => self::date($p['TIMESTAMP_X'] ?? null),
                ];
            }
            $out['subscribe'] = ['rubrics' => $rubrics, 'latest_issues' => $issues];
        }
        if (in_array('sender', $mods, true)) {
            $campaigns = [];
            $res = \Bitrix\Sender\MailingTable::getList(['select' => ['ID', 'NAME', 'ACTIVE', 'SITE_ID'], 'filter' => ['=IS_TRIGGER' => 'N'], 'order' => ['ID' => 'DESC'], 'limit' => 50]);
            while ($c = $res->fetch()) {
                $campaigns[] = ['campaign_id' => (int)$c['ID'], 'name' => (string)$c['NAME'], 'active' => $c['ACTIVE'] === 'Y', 'site' => (string)$c['SITE_ID']];
            }
            $segments = [];
            $res = \Bitrix\Sender\GroupTable::getList(['select' => ['ID', 'NAME', 'ADDRESS_COUNT', 'HIDDEN'], 'filter' => ['=HIDDEN' => 'N'], 'order' => ['ID' => 'DESC'], 'limit' => 100]);
            while ($g = $res->fetch()) {
                $segments[] = ['segment_id' => (int)$g['ID'], 'name' => (string)$g['NAME'], 'recipients' => (int)$g['ADDRESS_COUNT']];
            }
            $letters = [];
            $res = \Bitrix\Sender\Internals\Model\LetterTable::getList([
                'select' => ['ID', 'TITLE', 'STATUS', 'CAMPAIGN_ID', 'DATE_INSERT', 'MESSAGE_CODE'],
                'filter' => ['=IS_TRIGGER' => 'N'],
                'order' => ['ID' => 'DESC'],
                'limit' => 10,
            ]);
            while ($l = $res->fetch()) {
                $letters[] = [
                    'draft_id' => (int)$l['ID'],
                    'title' => (string)$l['TITLE'],
                    'channel' => (string)$l['MESSAGE_CODE'],
                    'status' => self::letterStatus((string)$l['STATUS']),
                    'campaign_id' => (int)$l['CAMPAIGN_ID'],
                    'created' => self::date($l['DATE_INSERT'] ?? null),
                ];
            }
            $out['sender'] = ['campaigns' => $campaigns, 'segments' => $segments, 'latest_letters' => $letters];
        }
        $out['note'] = 'The assistant only prepares drafts. A mailing is sent by the owner in the administrative part.';

        return $out;
    }

    private static function rubricSubscribers(int $rubricId): int
    {
        // active and confirmed subscriptions of the rubric
        $res = \CSubscription::GetList([], ['RUBRIC' => [$rubricId], 'ACTIVE' => 'Y', 'CONFIRMED' => 'Y'], ['nPageSize' => 1, 'iNumPage' => 1]);

        return (int)$res->NavRecordCount;
    }

    private static function postingStatus(string $s): string
    {
        return ['D' => 'draft', 'S' => 'sent', 'P' => 'sending', 'E' => 'sent with errors', 'W' => 'waiting'][$s] ?? $s;
    }

    private static function letterStatus(string $s): string
    {
        return ['N' => 'draft', 'I' => 'draft', 'R' => 'ready', 'S' => 'sending', 'W' => 'waiting', 'T' => 'planned', 'P' => 'paused', 'Y' => 'sent', 'X' => 'stopped', 'H' => 'halted'][$s] ?? $s;
    }

    // ----- the draft ----------------------------------------------------------------------

    private static function subject($value): string
    {
        $value = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '';
        if ($value === '') {
            throw new SystemException("'subject' is required.");
        }
        if (mb_strlen($value) > self::MAX_SUBJECT || preg_match('/[\x00-\x1F<>]/', $value)) {
            throw new SystemException("'subject' must be plain text up to " . self::MAX_SUBJECT . ' characters.');
        }

        return $value;
    }

    /** Tags a letter may keep, with their attributes: no style, no event handlers, no scripts. */
    private const LETTER_TAGS = [
        'p' => ['align'], 'br' => [], 'hr' => [], 'b' => [], 'i' => [], 'u' => [], 's' => [], 'strong' => [], 'em' => [],
        'sub' => [], 'sup' => [], 'small' => [], 'span' => [], 'div' => ['align'], 'blockquote' => [],
        'a' => ['href', 'title', 'target'], 'img' => ['src', 'alt', 'title', 'width', 'height'],
        'ul' => [], 'ol' => [], 'li' => [], 'h1' => ['align'], 'h2' => ['align'], 'h3' => ['align'], 'h4' => ['align'],
        'table' => ['width', 'cellpadding', 'cellspacing', 'border', 'align'], 'thead' => [], 'tbody' => [], 'tfoot' => [],
        'tr' => ['align'], 'td' => ['width', 'height', 'colspan', 'rowspan', 'align', 'valign'],
        'th' => ['width', 'height', 'colspan', 'rowspan', 'align', 'valign'], 'caption' => [],
    ];

    /**
     * The letter as HTML that a mail client and the editor of the administrative part can show safely.
     * The Bitrix sanitizer (CBXSanitizer) keeps only the tags and attributes of LETTER_TAGS; links then keep
     * http, https and mailto addresses only, pictures http and https, whatever entities or spacing hide
     * the scheme. What was removed is reported in words.
     *
     * @return array{0: string, 1: string[]}
     */
    public static function cleanHtml($value): array
    {
        $html = is_string($value) ? str_replace("\r\n", "\n", $value) : '';
        if (trim($html) === '') {
            throw new SystemException("'html' is required: the text of the letter.");
        }
        if (strlen($html) > self::MAX_HTML) {
            throw new SystemException('The letter must be at most 200 KB.');
        }
        if (strpos($html, '<?') !== false || strpos($html, "\0") !== false) {
            throw new SystemException('The letter is HTML: no PHP code.');
        }

        // what will go, in words (the sanitizer itself does not say)
        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $removed = [];
        $found = [
            'scripts' => '~<\s*script\b~i',
            'frames' => '~<\s*(iframe|frame|frameset)\b~i',
            'embedded objects' => '~<\s*(object|embed|applet|svg|math)\b~i',
            'forms' => '~<\s*/?\s*(form|input|button|select|textarea)\b~i',
            'event handlers' => '~[\s/"\'](on[a-z]+)\s*=~i',
            'javascript links' => '~(javascript|vbscript|data)\s*:~i',
            'styles' => '~<\s*style\b|\sstyle\s*=~i',
            'meta refresh' => '~<\s*meta\b~i',
        ];
        foreach ($found as $what => $re) {
            if (preg_match($re, $decoded)) {
                $removed[] = $what;
            }
        }
        $other = [];
        if (preg_match_all('~<\s*/?\s*([a-z][a-z0-9]*)~i', $html, $m)) {
            foreach (array_unique(array_map('strtolower', $m[1])) as $tag) {
                if (!isset(self::LETTER_TAGS[$tag]) && !in_array($tag, ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'form', 'input', 'button', 'select', 'textarea', 'style', 'meta', 'html', 'head', 'body', 'title'], true)) {
                    $other[] = $tag;
                }
            }
        }
        if ($other) {
            $removed[] = 'other tags (' . implode(', ', array_slice($other, 0, 10)) . ')';
        }

        // a whole document is cut to its body: head, title and styles are not text of the letter
        if (preg_match('~<body\b[^>]*>(.*)</body\s*>~is', $html, $body)) {
            $html = $body[1];
        }
        $sanitizer = new \CBXSanitizer();
        $sanitizer->SetLevel(\CBXSanitizer::SECURE_LEVEL_HIGH);
        $sanitizer->DelAllTags();
        $sanitizer->AddTags(self::LETTER_TAGS);
        $sanitizer->ApplyDoubleEncode(false);
        $sanitizer->DeleteSanitizedTags(true);
        if (method_exists($sanitizer, 'setDelTagsWithContent')) {
            $sanitizer->setDelTagsWithContent(['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'noscript', 'template', 'title', 'head']);
        }
        $clean = (string)$sanitizer->SanitizeHtml($html);

        // links and pictures: only addresses a letter needs, checked after decoding entities
        $clean = (string)preg_replace_callback('~\s(href|src)\s*=\s*(["\'])(.*?)\2~is', static function (array $a): string {
            $url = trim(html_entity_decode($a[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $url = (string)preg_replace('~[\x00-\x20]+~', '', $url);
            $ok = strtolower($a[1]) === 'src'
                ? (bool)preg_match('~^https?://~i', $url)
                : (bool)preg_match('~^(https?://|mailto:|#)~i', $url);

            return $ok ? ' ' . $a[1] . '=' . $a[2] . $a[3] . $a[2] : '';
        }, $clean);

        return [$clean, $removed];
    }

    private static function fromEmail($value, array $allowed): string
    {
        $value = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '';
        if ($value === '') {
            return (string)($allowed[0] ?? '');
        }
        if (!check_email($value)) {
            throw new SystemException("'from_email' is not an e-mail address.");
        }
        if ($allowed && !in_array(mb_strtolower($value), array_map('mb_strtolower', $allowed), true)) {
            throw new SystemException("'from_email' {$value} is not among the senders allowed on the site: " . implode(', ', $allowed) . '.');
        }

        return $value;
    }

    /** @return int[] */
    private static function ids($value, string $name): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || count($value) > self::MAX_TARGETS) {
            throw new SystemException("'{$name}' must be a list of up to " . self::MAX_TARGETS . ' ids.');
        }

        return array_values(array_unique(array_filter(array_map('intval', $value), static fn($id) => $id > 0)));
    }

    /**
     * A draft of a mailing. module: subscribe | sender (chosen by what is given: rubric_ids go to
     * subscribe, segment_ids to sender); subject; html; from_email (optional, one of the site's
     * senders). A preview unless dry_run=false. Never sent.
     */
    public static function createMailingDraft(array $params): array
    {
        $mods = self::gate();
        $dry = !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
        $rubricIds = self::ids($params['rubric_ids'] ?? null, 'rubric_ids');
        $segmentIds = self::ids($params['segment_ids'] ?? null, 'segment_ids');
        $module = isset($params['module']) && $params['module'] !== '' ? (string)$params['module'] : ($segmentIds ? 'sender' : ($rubricIds ? 'subscribe' : ''));
        if (!in_array($module, ['subscribe', 'sender'], true)) {
            throw new SystemException("Name the recipients: 'rubric_ids' (subscription rubrics) or 'segment_ids' (email-marketing segments); see bitrix_list_mailings.");
        }
        if (!in_array($module, $mods, true)) {
            throw new SystemException("Module {$module} is not installed on this site. Installed: " . implode(', ', $mods) . '.');
        }
        $subject = self::subject($params['subject'] ?? null);
        [$html, $removed] = self::cleanHtml($params['html'] ?? null);

        return $module === 'subscribe'
            ? self::subscribeDraft($rubricIds, $subject, $html, $removed, $params['from_email'] ?? null, $dry)
            : self::senderDraft($segmentIds, (int)($params['campaign_id'] ?? 0), $subject, $html, $removed, $params['from_email'] ?? null, $dry);
    }

    private static function subscribeDraft(array $rubricIds, string $subject, string $html, array $removed, $from, bool $dry): array
    {
        if (!$rubricIds) {
            throw new SystemException("'rubric_ids' is required for a subscription issue.");
        }
        $rubrics = [];
        $recipients = 0;
        foreach ($rubricIds as $id) {
            $r = \CRubric::GetByID($id)->Fetch();
            if (!$r) {
                throw new SystemException("Rubric #{$id} not found.");
            }
            $n = self::rubricSubscribers($id);
            $recipients += $n;
            $rubrics[] = ['rubric_id' => $id, 'name' => (string)$r['NAME'], 'subscribers' => $n, 'from' => trim((string)($r['FROM_FIELD'] ?? ''))];
        }
        $allowed = array_values(array_filter(array_unique([
            (string)Option::get('subscribe', 'default_from', ''),
            $rubrics[0]['from'],
            (string)Option::get('main', 'email_from', ''),
        ]), static fn($e) => $e !== '' && check_email($e)));
        $fromEmail = self::fromEmail($from, $allowed);
        if ($fromEmail === '') {
            throw new SystemException('The site has no sender address for mailings: set it in the settings of the subscribe module or pass from_email.');
        }
        $preview = [
            'dry_run' => $dry,
            'module' => 'subscribe',
            'rubrics' => array_map(static function ($r) {
                unset($r['from']);

                return $r;
            }, $rubrics),
            'recipients_about' => $recipients,
            'subject' => $subject,
            'from' => $fromEmail,
            'html_bytes' => strlen($html),
            'removed_from_html' => $removed ?: null,
            'will_send' => false,
            'note' => 'Only a draft is saved: nothing is sent. Subscribers of several rubrics get one letter, so the real number may be lower.',
        ];
        if ($dry) {
            return $preview;
        }
        $posting = new \CPosting();
        $id = (int)$posting->Add([
            'FROM_FIELD' => $fromEmail,
            'TO_FIELD' => $fromEmail,
            'SUBJECT' => $subject,
            'BODY_TYPE' => 'html',
            'BODY' => $html,
            'DIRECT_SEND' => 'Y',
            'CHARSET' => defined('SITE_CHARSET') ? SITE_CHARSET : 'UTF-8',
            'SUBSCR_FORMAT' => false,
            'STATUS' => 'D',
            'RUB_ID' => $rubricIds,
            'GROUP_ID' => [],
        ]);
        if ($id <= 0) {
            throw new SystemException('The draft was not saved: ' . trim(strip_tags((string)$posting->LAST_ERROR)));
        }

        return $preview + [
            'draft_id' => $id,
            'admin_url' => '/bitrix/admin/posting_edit.php?ID=' . $id . '&lang=' . LANGUAGE_ID,
            'message' => "Draft #{$id} is saved and NOT sent. The owner checks it and sends it in the administrative part: Services → Subscription → Issues.",
            'undo' => UndoService::make(
                [['action' => 'delete_mailing_draft', 'params' => ['module' => 'subscribe', 'draft_id' => $id, 'tag' => UndoService::tag('delete_mailing_draft', ['subscribe', $id])]]],
                ['mailing:subscribe:' . $id]
            ),
        ];
    }

    private static function senderDraft(array $segmentIds, int $campaignId, string $subject, string $html, array $removed, $from, bool $dry): array
    {
        if (!$segmentIds) {
            throw new SystemException("'segment_ids' is required for an email-marketing letter.");
        }
        $segments = [];
        $recipients = 0;
        foreach ($segmentIds as $id) {
            $g = \Bitrix\Sender\GroupTable::getRow(['select' => ['ID', 'NAME', 'ADDRESS_COUNT'], 'filter' => ['=ID' => $id]]);
            if (!$g) {
                throw new SystemException("Segment #{$id} not found.");
            }
            $recipients += (int)$g['ADDRESS_COUNT'];
            $segments[] = ['segment_id' => $id, 'name' => (string)$g['NAME'], 'recipients' => (int)$g['ADDRESS_COUNT']];
        }
        if ($campaignId > 0) {
            $c = \Bitrix\Sender\MailingTable::getRow(['select' => ['ID', 'NAME'], 'filter' => ['=ID' => $campaignId, '=IS_TRIGGER' => 'N']]);
            if (!$c) {
                throw new SystemException("Campaign #{$campaignId} not found.");
            }
            $campaignName = (string)$c['NAME'];
        } else {
            $campaignName = 'the default campaign of the site';
        }
        $allowed = [];
        foreach (\Bitrix\Sender\Integration\Sender\AllowedSender::getList() as $s) {
            if (!empty($s['email'])) {
                $allowed[] = (string)$s['email'];
            }
        }
        $main = (string)Option::get('main', 'email_from', '');
        if (!$allowed && $main !== '' && check_email($main)) {
            $allowed[] = $main;
        }
        $fromEmail = self::fromEmail($from, array_values(array_unique($allowed)));
        if ($fromEmail === '') {
            throw new SystemException('The site has no sender address for email marketing: add one in the module settings or pass from_email.');
        }
        $preview = [
            'dry_run' => $dry,
            'module' => 'sender',
            'campaign' => $campaignName,
            'segments' => $segments,
            'recipients_about' => $recipients,
            'subject' => $subject,
            'from' => $fromEmail,
            'html_bytes' => strlen($html),
            'removed_from_html' => $removed ?: null,
            'will_send' => false,
            'note' => 'Only a draft is saved: nothing is sent. Segment sizes are the module\'s last count; unsubscribed addresses are skipped at sending.',
        ];
        if ($dry) {
            return $preview;
        }
        $uid = (is_object($GLOBALS['USER'] ?? null) && $GLOBALS['USER']->IsAuthorized()) ? (int)$GLOBALS['USER']->GetID() : 0;
        $letter = new \Bitrix\Sender\Entity\Letter();
        $data = [
            'TITLE' => $subject,
            'SEGMENTS_INCLUDE' => $segmentIds,
            'SEGMENTS_EXCLUDE' => [],
            'IS_TRIGGER' => 'N',
            'MESSAGE_CODE' => 'mail',
            'CAMPAIGN_ID' => $campaignId > 0 ? $campaignId : \Bitrix\Sender\Entity\Campaign::getDefaultId(\CSite::GetDefSite()),
        ];
        if ($uid > 0) {
            $data['CREATED_BY'] = $uid;
            $data['UPDATED_BY'] = $uid;
        }
        $letter->mergeData($data);
        $message = $letter->getMessage();
        $configuration = $message->getConfiguration();
        $configuration->set('SUBJECT', $subject);
        $configuration->set('EMAIL_FROM', $fromEmail);
        $configuration->set('MESSAGE', $html);
        $saved = $message->saveConfiguration($configuration);
        if (!$saved->isSuccess()) {
            throw new SystemException('The letter was not saved: ' . implode('; ', $saved->getErrorMessages()));
        }
        $letter->set('MESSAGE_ID', $configuration->getId());
        $letter->save();
        if ($letter->hasErrors() || !$letter->getId()) {
            throw new SystemException('The letter was not saved: ' . implode('; ', $letter->getErrors()->getErrorMessages()));
        }
        $id = (int)$letter->getId();

        return $preview + [
            'draft_id' => $id,
            'admin_url' => '/bitrix/admin/sender_letters.php?edit&ID=' . $id . '&lang=' . LANGUAGE_ID,
            'message' => "Letter #{$id} is saved as a draft and NOT sent. The owner checks it and sends it in the administrative part: Marketing → Email marketing → Letters.",
            'undo' => UndoService::make(
                [['action' => 'delete_mailing_draft', 'params' => ['module' => 'sender', 'draft_id' => $id, 'tag' => UndoService::tag('delete_mailing_draft', ['sender', $id])]]],
                ['mailing:sender:' . $id]
            ),
        ];
    }

    /** Undo of a draft: deleted only if this site issued it and it is still unsent. */
    public static function deleteMailingDraft(array $params): array
    {
        self::gate();
        $module = (string)($params['module'] ?? '');
        $id = (int)($params['draft_id'] ?? 0);
        UndoService::assertTag('delete_mailing_draft', [$module, $id], $params['tag'] ?? null);
        if ($module === 'subscribe') {
            $p = \CPosting::GetByID($id)->Fetch();
            if (!$p) {
                return ['draft_id' => $id, 'message' => 'The draft was already deleted.'];
            }
            if ((string)$p['STATUS'] !== 'D') {
                throw new SystemException("Issue #{$id} is no longer a draft (it was sent or is being sent): it is kept.");
            }
            \CPosting::Delete($id);
        } elseif ($module === 'sender') {
            $l = \Bitrix\Sender\Internals\Model\LetterTable::getRow(['select' => ['ID', 'STATUS'], 'filter' => ['=ID' => $id]]);
            if (!$l) {
                return ['draft_id' => $id, 'message' => 'The draft was already deleted.'];
            }
            if (!in_array((string)$l['STATUS'], ['N', 'I'], true)) {
                throw new SystemException("Letter #{$id} is no longer a draft (it was planned or sent): it is kept.");
            }
            \Bitrix\Sender\Entity\Letter::removeById($id);
        } else {
            throw new SystemException("Unknown module '{$module}'.");
        }

        return ['draft_id' => $id, 'message' => 'The draft is deleted.'];
    }
}
