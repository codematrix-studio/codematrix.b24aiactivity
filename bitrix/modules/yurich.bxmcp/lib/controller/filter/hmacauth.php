<?php
namespace Mcp\Gateway\Controller\Filter;

use Bitrix\Main\Context;
use Bitrix\Main\Engine\ActionFilter\Base;
use Bitrix\Main\Error;
use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Mcp\Gateway\Service\SecurityService;

class HmacAuth extends Base
{
    /**
     * Intercept action execution and verify HMAC signature and timestamp.
     */
    public function onBeforeAction(Event $event): ?EventResult
    {
        $request = Context::getCurrent()->getRequest();

        // Retrieve headers (supports both normalized getHeader and $_SERVER fallback)
        $timestampHeader = $request->getHeader('X-MCP-Timestamp')
            ?? $_SERVER['HTTP_X_MCP_TIMESTAMP']
            ?? null;

        $signatureHeader = $request->getHeader('X-MCP-Signature')
            ?? $_SERVER['HTTP_X_MCP_SIGNATURE']
            ?? null;

        if (empty($timestampHeader) || empty($signatureHeader)) {
            $this->addError(new Error('Access denied.', 401));
            return new EventResult(EventResult::ERROR, null, 'yurich.bxmcp', $this);
        }

        // Get raw request body
        $rawBody = (string)file_get_contents('php://input');

        // Validate via SecurityService
        $validation = SecurityService::validateRequest(
            $rawBody,
            (int)$timestampHeader,
            (string)$signatureHeader
        );

        if (!$validation['valid']) {
            // the reason stays in the event log: the caller learns nothing about the key, the IP list or the clock
            SecurityService::logWarning('MCP controller request rejected: ' . $validation['error']);
            $this->addError(new Error('Access denied.', 403));
            return new EventResult(EventResult::ERROR, null, 'yurich.bxmcp', $this);
        }

        return null;
    }
}
