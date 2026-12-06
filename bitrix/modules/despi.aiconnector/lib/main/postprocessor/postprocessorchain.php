<?php


namespace Despi\Aiconnector\Main\Postprocessor;

class PostprocessorChain
{
    
    private array $postprocessors;

    


    public function __construct(array $postprocessors = [])
    {
        $this->postprocessors = $postprocessors;
    }

    public function add(PostprocessorInterface $postprocessor): self
    {
        $this->postprocessors[] = $postprocessor;
        return $this;
    }

    public function apply(string $content): string
    {
        foreach ($this->postprocessors as $postprocessor) {
            $content = $postprocessor->process($content);
        }
        return $content;
    }

    public function isEmpty(): bool
    {
        return $this->postprocessors === [];
    }

    public function count(): int
    {
        return count($this->postprocessors);
    }
}
