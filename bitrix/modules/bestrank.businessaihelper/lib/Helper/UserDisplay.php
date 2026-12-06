<?php

namespace Bestrank\BusinessAiHelper\Helper;

class UserDisplay
{
    public static function resolveHistoryCreatedByUserId(?string $workflowId = null): int
    {
        if ($workflowId !== null && $workflowId !== '') {
            $stateInfo = \CBPStateService::getWorkflowStateInfo($workflowId);
            $startedBy = (int)($stateInfo['STARTED_BY'] ?? 0);
            if ($startedBy > 0) {
                return $startedBy;
            }
        }

        global $USER;
        if ($USER instanceof \CUser && $USER->IsAuthorized()) {
            return (int)$USER->GetID();
        }

        return (new \CBPWorkflowTemplateUser(\CBPWorkflowTemplateUser::CurrentUser))->getId();
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function formatUserName(array $user, bool $encodeForHtml = false): string
    {
        $formatted = (string)\CUser::FormatName(
            \CSite::GetNameFormat(false),
            $user,
            true,
            false,
        );

        $formatted = self::replaceAngleBracketsWithGuillemets($formatted);

        return $encodeForHtml ? htmlspecialcharsbx($formatted) : $formatted;
    }

    private static function replaceAngleBracketsWithGuillemets(string $name): string
    {
        return str_replace(['<', '>'], ['«', '»'], $name);
    }
}