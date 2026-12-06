<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

class PipelineValidationReport
{
    


    public function __construct(
        public readonly array $issues = [],
    ) {}

    


    public function isValid(): bool
    {
        return $this->getErrors() === [];
    }

    


    public function getErrors(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn(PipelineValidationIssue $issue): bool => $issue->isError(),
        ));
    }

    


    public function getWarnings(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn(PipelineValidationIssue $issue): bool => !$issue->isError(),
        ));
    }

    




    public function getMessages(): array
    {
        $messages = [];
        foreach ($this->getErrors() as $issue) {
            $messages[] = $issue->message;
        }

        return $messages;
    }

    


    public function getSummary(): string
    {
        return implode('; ', $this->getMessages());
    }

    


    public function toArray(): array
    {
        $issues = [];
        foreach ($this->issues as $issue) {
            $issues[] = $issue->toArray();
        }

        return [
            'valid' => $this->isValid(),
            'issues' => $issues,
        ];
    }
}
