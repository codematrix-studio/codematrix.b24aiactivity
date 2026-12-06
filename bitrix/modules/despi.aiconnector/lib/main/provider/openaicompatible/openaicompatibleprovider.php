<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible;

use Despi\Aiconnector\Main\Dto\ChatMessage;
use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\OpenaiCompatibleAuthScheme;
use Despi\Aiconnector\Main\Enum\OpenaiCompatibleImageMode;
use Despi\Aiconnector\Main\Enum\OpenaiCompatibleReasoningFormat;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageModerationRefusal;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageRawSanitizer;
use Despi\Aiconnector\Main\Provider\Image\ImageRequest;
use Despi\Aiconnector\Main\Provider\Image\OpenaiImagesApi;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\OpenAICompatible\Reasoning\OpenaiCompatibleReasoningConfig;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;
use Despi\Aiconnector\Main\Provider\ProviderNonJsonErrorException;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningAwareInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningConfigInterface;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningSettingsResolver;
use Despi\Aiconnector\Main\Provider\Reasoning\ReasoningState;
use Despi\Aiconnector\Main\Services\HttpHeaderLines;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

class OpenAICompatibleProvider extends OpenaiProvider implements ReasoningAwareInterface, ImageGenerationAwareInterface
{
    use ReasoningState;

    
    private const CHAT_COMPLETIONS_SUFFIX = OpenaiCompatibleEndpoint::CHAT_COMPLETIONS_SUFFIX;

    private const MODELS_SUFFIX = '/models';

    
    private const HTTP_NOT_FOUND = 404;

    
    private const HTTP_BAD_REQUEST = 400;

    
    private const LEADING_THINK_BLOCK_PATTERN = '/^\s*<(think|thinking)\s*>.*?<\/\1\s*>/is';

    private const THINK_OPEN_TAG_PATTERN = '/<(?:think|thinking)\s*>/i';

    private const THINK_CLOSE_TAG_PATTERN = '/<\/(?:think|thinking)\s*>/i';

    
    private const AUTH_HEADER_DISPLAY_LENGTH = 100;

    private OpenaiCompatibleAuthScheme $authScheme;

    
    private ModelMaskList $visionModels;

    
    private OpenaiCompatibleImageMode $imageMode;

    
    private ModelMaskList $imageModels;

    




    private array $imageExtra;

    





    private array $lastErrorBody = [];

    private string $authHeader;

    
    private int $maxInputImages;

    private OpenaiCompatibleReasoningFormat $reasoningFormat;

    protected function getDefaultEndpoint(): string
    {
        return '';
    }

    






    public function listModels(): array
    {
        return $this->parseModelsResponse($this->httpGet($this->getModelsEndpoint(), $this->getAuthHeaders()));
    }

    












    protected function resolveCatalogModalities(string $modelId, array $item = []): array
    {
        $masked = $this->visionModels->matches($modelId);
        [$input, $output] = OpenaiCompatibleModalities::resolve($item, $masked);
        if ($input === [] && $output === []) {
            [$input, $output] = parent::resolveCatalogModalities($modelId, $item);
        }

        return $this->visionModels->masks() !== [] && !$masked
            ? OpenaiCompatibleModalities::withoutImageInput($input, $output)
            : [$input, $output];
    }

    protected function getChatEndpoint(): string
    {
        return $this->buildEndpointUrl(self::CHAT_COMPLETIONS_SUFFIX);
    }

    protected function getModelsEndpoint(): string
    {
        return $this->buildEndpointUrl(self::MODELS_SUFFIX);
    }

    






    public function __construct(
        ProviderConfig $config,
        ?OpenaiCompatibleAuthScheme $authScheme = null,
        ?string $authHeader = null,
        ?OpenaiCompatibleReasoningFormat $reasoningFormat = null,
        ?string $visionModels = null,
        ?OpenaiCompatibleImageMode $imageMode = null,
        ?string $imageModels = null,
        ?array $imageExtra = null,
        ?int $maxInputImages = null,
    ) {
        parent::__construct($config);

        $this->authScheme = $authScheme ?? SettingsUtils::resolveOpenaiCompatibleAuthScheme();
        $this->authHeader = trim($authHeader ?? SettingsUtils::resolveOpenaiCompatibleAuthHeader());
        $this->reasoningFormat = $reasoningFormat ?? SettingsUtils::resolveOpenaiCompatibleReasoningFormat();
        $this->visionModels = new ModelMaskList($visionModels ?? SettingsUtils::resolveOpenaiCompatibleVisionModels());
        $this->imageMode = $imageMode ?? SettingsUtils::resolveOpenaiCompatibleImageMode();
        $this->imageModels = new ModelMaskList($imageModels ?? SettingsUtils::resolveOpenaiCompatibleImageModels());
        $this->imageExtra = $imageExtra ?? SettingsUtils::resolveOpenaiCompatibleImageExtra();
        $this->maxInputImages = max(0, $maxInputImages ?? SettingsUtils::resolveOpenaiCompatibleMaxInputImages());
    }

    




    public static function maxInputImages(): int
    {
        return SettingsUtils::resolveOpenaiCompatibleMaxInputImages();
    }

    


    protected function inputImagesLimit(): int
    {
        return $this->maxInputImages;
    }

    





    public static function modelAcceptsImages(string $model): bool
    {
        $imageMode = SettingsUtils::resolveOpenaiCompatibleImageMode();
        $imageModel = $imageMode !== OpenaiCompatibleImageMode::None
            && (new ModelMaskList(SettingsUtils::resolveOpenaiCompatibleImageModels()))->matches($model);

        return OpenaiCompatibleModalities::closedVisionRule(
            new ModelMaskList(SettingsUtils::resolveOpenaiCompatibleVisionModels()),
            $model,
            $imageModel,
        ) !== false;
    }

    




    protected function modelAcceptsImageInput(string $model): bool
    {
        return OpenaiCompatibleModalities::closedVisionRule($this->visionModels, $model, $this->isImageModel($model))
            ?? parent::modelAcceptsImageInput($model);
    }

    









    protected function parseModelsResponse(array $response): array
    {
        return array_map(
            fn(ModelInfo $model): ModelInfo => $this->isImageModel($model->id)
                ? OpenaiCompatibleImageClient::catalogModel($model, $this->imageMode)
                : OpenaiCompatibleImageClient::withoutImageOutput($model),
            parent::parseModelsResponse($response),
        );
    }

    





    public static function imageInputCeiling(): ?int
    {
        return self::imageInputCeilingFor(SettingsUtils::resolveOpenaiCompatibleImageMode(), self::maxInputImages());
    }

    







    public static function imageModelInputMimes(string $modelId): ?array
    {
        return OpenaiCompatibleImageClient::inputMimes(SettingsUtils::resolveOpenaiCompatibleImageMode(), $modelId);
    }

    





    public static function imageInputCeilingFor(OpenaiCompatibleImageMode $mode, int $chatLimit = 0): ?int
    {
        return match ($mode) {
            OpenaiCompatibleImageMode::ImagesApi => OpenaiCompatibleImageClient::IMAGES_API_MAX_INPUTS,
            OpenaiCompatibleImageMode::Chat => $chatLimit > 0 ? $chatLimit : null,
            OpenaiCompatibleImageMode::None => null,
        };
    }

    



    public function supportsImageGeneration(string $modelOverride = ''): bool
    {
        return $this->isImageModel($this->resolveModel($modelOverride));
    }

    





    public function describeImageParams(string $modelOverride = ''): array
    {
        $model = $this->resolveModel($modelOverride);

        return $this->isImageModel($model) ? OpenaiCompatibleImageClient::describeParams($this->imageMode, $model) : [];
    }

    





    public function generateImages(ImageRequest $request): ProviderResponse
    {
        $model = trim($this->resolveModel($request->model));
        if ($this->imageMode === OpenaiCompatibleImageMode::None) {
            throw new ProviderException(0, LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_IMAGE_DISABLED'), ProviderErrorScope::StepFatal);
        }
        if (!$this->imageModels->matches($model)) {
            throw new ProviderException(
                0,
                LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_IMAGE_MODEL_UNSUPPORTED', ['#MODEL#' => $model]),
                ProviderErrorScope::StepFatal,
            );
        }

        return $this->imageMode === OpenaiCompatibleImageMode::Chat
            ? $this->generateViaChat($request, $model)
            : $this->generateViaImagesApi($request, $model);
    }

    




    public function submitImages(ImageRequest $request): DeferredSubmitResult
    {
        unset($request);
        throw new ProviderException(0, LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_IMAGE_ASYNC_UNSUPPORTED'), ProviderErrorScope::StepFatal);
    }

    













    private function generateViaImagesApi(ImageRequest $request, string $model): ProviderResponse
    {
        $image = OpenaiCompatibleImageClient::imagesApiInput($request, $model);
        $prompt = OpenaiCompatibleImageClient::requirePrompt($request);
        $params = OpenaiCompatibleImageClient::stepParams($request->params, $model);

        if ($image === null) {
            $url = $this->buildEndpointUrl(OpenaiImagesApi::GENERATIONS_PATH);
            $send = fn(bool $full, int $count): array => $this->postImageRequest(
                $url,
                OpenaiCompatibleImageClient::imagesBody($model, $prompt, $params, $count, $this->imageExtra, $full),
            );
        } else {
            [$bytes, $mime] = $image;
            $url = $this->buildEndpointUrl(OpenaiImagesApi::EDITS_PATH);
            $send = fn(bool $full, int $count): array => $this->postImageRequest(
                $url,
                OpenaiCompatibleImageClient::editFields($model, $prompt, $params, $count, $this->imageExtra, $bytes, $mime, $full),
                true,
            );
        }

        $perCall = OpenaiCompatibleImageClient::maxPerCall($model);
        $responses = [];
        $failure = null;
        try {
            for ($left = OpenaiCompatibleImageClient::stepCount($request->count); $left > 0; $left -= $perCall) {
                $this->sendWithRetry($send, min($left, $perCall), $responses);
            }
        } catch (\RuntimeException $e) {
            $failure = $e;
        }

        $media = [];
        foreach ($responses as $response) {
            array_push($media, ...OpenaiImagesApi::extractMedia($response));
        }

        return $this->imageResponse($responses, $model, $media, false, $failure);
    }

    











    private function generateViaChat(ImageRequest $request, string $model): ProviderResponse
    {
        $messages = [];
        if (trim($request->systemPrompt) !== '') {
            $messages[] = ChatMessage::system($request->systemPrompt);
        }
        $messages[] = $request->parts !== [] ? ChatMessage::userParts($request->parts) : ChatMessage::user($request->prompt);
        if (!$request->hasInputImages()) {
            OpenaiCompatibleImageClient::requirePrompt($request);
        }
        $this->assertImageInputAccepted($messages, $model);

        $body = OpenaiCompatibleImageClient::chatBody(
            $model,
            array_map(fn(ChatMessage $message): array => $this->serializeMessage($message), $messages),
            $this->imageExtra,
        );

        $responses = [];
        $media = [];
        $texts = [];
        $failure = null;
        try {
            for ($i = OpenaiCompatibleImageClient::stepCount($request->count); $i > 0; $i--) {
                $response = $this->postImageRequest($this->getChatEndpoint(), $body);
                $responses[] = $response;
                $parsed = $this->parseChatResponse($response);
                array_push($media, ...$parsed->outputMedia);
                if (trim($parsed->content) !== '') {
                    $texts[] = trim($parsed->content);
                }
            }
        } catch (\RuntimeException $e) {
            $failure = $e;
        }

        return $this->imageResponse($responses, $model, $media, true, $failure, implode("\n\n", $texts));
    }

    









    private function sendWithRetry(\Closure $send, int $count, array &$responses): void
    {
        try {
            $responses[] = $send(true, $count);
            return;
        } catch (ProviderException $e) {
            if ($e->httpStatus !== self::HTTP_BAD_REQUEST || OpenaiImagesApi::moderationReason($this->lastErrorBody) !== null) {
                throw $e;
            }
        }

        
        for ($i = 0; $i < max(1, $count); $i++) {
            $responses[] = $send(false, 1);
        }
    }

    







    private function postImageRequest(string $url, array $payload, bool $multipart = false): array
    {
        $this->lastErrorBody = [];
        try {
            
            return $multipart
                ? $this->httpPostMultipart($url, $payload, $this->getAuthHeaders())
                : $this->httpPost($url, $payload, $this->getAuthHeaders());
        } catch (ProviderException $e) {
            $reason = OpenaiImagesApi::moderationReason($this->lastErrorBody);

            throw $reason === null ? $e : ImageModerationRefusal::exception($reason, $e->httpStatus);
        }
    }

    

















    private function imageResponse(
        array $responses,
        string $model,
        array $media,
        bool $chat = false,
        ?\RuntimeException $failure = null,
        string $content = '',
    ): ProviderResponse {
        $tokens = new TokenUsage(0, 0);
        $last = [];
        foreach ($responses as $response) {
            $tokens = $tokens->add($chat ? $this->extractTokenUsage($response) : OpenaiImagesApi::tokenUsage($response));
            $last = $response;
        }

        
        $raw = ImageRawSanitizer::sanitize($last);

        $costDetails = [];
        if ($failure !== null) {
            if ($media === []) {
                
                
                if (($failure instanceof ProviderException || $failure instanceof ProviderTransportException) && $responses !== []) {
                    $failure->withPaidResponse(new ProviderResponse(content: $content, tokenUsage: $tokens, model: $model, raw: $raw));
                }
                throw $failure;
            }
            $costDetails['image'] = ['batch_error' => $failure->getMessage()];
            if ($failure instanceof ProviderException && $failure->httpStatus > 0) {
                $costDetails['image']['batch_error_http'] = $failure->httpStatus;
            }
        }

        return new ProviderResponse(
            content: $content,
            tokenUsage: $tokens,
            model: $model,
            raw: $raw,
            costDetails: $costDetails,
            outputMedia: $media,
        );
    }

    





    protected function classifyErrorResponse(int $httpStatus, array $response): ProviderErrorScope
    {
        $this->lastErrorBody = $response;

        return parent::classifyErrorResponse($httpStatus, $response);
    }

    


    private function isImageModel(string $model): bool
    {
        return $this->imageMode !== OpenaiCompatibleImageMode::None && $this->imageModels->matches($model);
    }

    







    public function buildReasoningConfig(array $raw): ?ReasoningConfigInterface
    {
        return OpenaiCompatibleReasoningConfig::fromNormalized(
            $this->reasoningFormat,
            ReasoningSettingsResolver::normalize($raw),
        );
    }

    



    protected function applyRequestBodyExtensions(array $body): array
    {
        $body = parent::applyRequestBodyExtensions($body);

        if ($this->isReasoningEnabled()
            && $this->reasoningConfig instanceof OpenaiCompatibleReasoningConfig
            && $this->reasoningConfig->format === $this->reasoningFormat
        ) {
            $body = array_merge($body, $this->reasoningConfig->toRequestFields());
        }

        return $body;
    }

    










    protected function getAuthHeaders(): array
    {
        $apiKey = $this->config->apiKey;
        if ($apiKey === '') {
            return [];
        }

        return match ($this->authScheme) {
            OpenaiCompatibleAuthScheme::Bearer => ['Authorization' => "Bearer {$apiKey}"],
            OpenaiCompatibleAuthScheme::ApiKey => ['Authorization' => "Api-Key {$apiKey}"],
            OpenaiCompatibleAuthScheme::Header => [$this->resolveCustomAuthHeaderName() => $apiKey],
            OpenaiCompatibleAuthScheme::None => [],
        };
    }

    


    private function resolveCustomAuthHeaderName(): string
    {
        $name = $this->authHeader;

        if ($name === '') {
            throw new \RuntimeException(LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_AUTH_HEADER_EMPTY'));
        }

        if (!HttpHeaderLines::isValidName($name) || HttpHeaderLines::isReservedName($name)) {
            $printable = mb_substr(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $name) ?? '', 0, self::AUTH_HEADER_DISPLAY_LENGTH);
            throw new \RuntimeException(LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_AUTH_HEADER_INVALID', ['#NAME#' => $printable]));
        }

        return $name;
    }

    






    protected function parseChatResponse(array $response): ProviderResponse
    {
        $parsed = parent::parseChatResponse($response);
        $content = self::stripLeadingThinkBlock($parsed->content);

        return $content === $parsed->content ? $parsed : $parsed->withContent($content);
    }

    








    public static function stripLeadingThinkBlock(string $content): string
    {
        if (preg_match(self::LEADING_THINK_BLOCK_PATTERN, $content, $match) === 1) {
            return ltrim(substr($content, strlen($match[0])));
        }

        if (preg_match(self::THINK_CLOSE_TAG_PATTERN, $content, $close, PREG_OFFSET_CAPTURE) !== 1) {
            return $content;
        }

        $closeOffset = $close[0][1];
        if (preg_match(self::THINK_OPEN_TAG_PATTERN, substr($content, 0, $closeOffset)) === 1) {
            return $content;
        }

        return ltrim(substr($content, $closeOffset + strlen($close[0][0])));
    }

    





    protected function supportsJsonMode(string $model): bool
    {
        unset($model);
        return true;
    }

    




    protected function httpPost(string $url, array $body, array $headers = []): array
    {
        try {
            return $this->transportPost($url, $body, $headers);
        } catch (\RuntimeException $e) {
            throw $this->translateNotFound($e, $url);
        }
    }

    



    protected function httpGet(string $url, array $headers = []): array
    {
        try {
            return $this->transportGet($url, $headers);
        } catch (\RuntimeException $e) {
            throw $this->translateNotFound($e, $url);
        }
    }

    




    protected function httpPostMultipart(string $url, array $fields, array $headers = []): array
    {
        try {
            return $this->transportPostMultipart($url, $fields, $headers);
        } catch (\RuntimeException $e) {
            throw $this->translateNotFound($e, $url);
        }
    }

    






    protected function transportPostMultipart(string $url, array $fields, array $headers): array
    {
        return parent::httpPostMultipart($url, $fields, $headers);
    }

    







    protected function transportPost(string $url, array $body, array $headers): array
    {
        return parent::httpPost($url, $body, $headers);
    }

    





    protected function transportGet(string $url, array $headers): array
    {
        return parent::httpGet($url, $headers);
    }

    







    protected function translateNotFound(\RuntimeException $e, string $url): \RuntimeException
    {
        if ($e instanceof ProviderException) {
            if ($e->httpStatus !== self::HTTP_NOT_FOUND) {
                return $e;
            }

            $detail = $e instanceof ProviderNonJsonErrorException ? '' : trim($e->providerMessage);
            $message = $detail !== ''
                ? LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_NOT_FOUND_DETAIL', [
                    '#URL#' => self::describeRequestUrl($url),
                    '#MESSAGE#' => $detail,
                ])
                : LangMsg::get('OPENAI_COMPATIBLE_PROVIDER_NOT_FOUND', ['#URL#' => self::describeRequestUrl($url)]);

            return new ProviderException(self::HTTP_NOT_FOUND, $message, $e->scope, $e);
        }

        return $e;
    }

    



    public static function describeRequestUrl(string $url): string
    {
        $parts = parse_url($url);

        if (!is_array($parts) || !isset($parts['host'])) {
            
            $stripped = preg_replace('/[?#].*$/s', '', $url) ?? '';

            return preg_replace('#^([^:/?\#]+://)[^@/]*@#', '$1', $stripped) ?? '';
        }

        $result = isset($parts['scheme']) ? $parts['scheme'] . '://' : '//';
        $result .= $parts['host'];
        if (isset($parts['port'])) {
            $result .= ':' . $parts['port'];
        }

        return $result . ($parts['path'] ?? '');
    }

    





    private function buildEndpointUrl(string $suffix): string
    {
        return OpenaiCompatibleEndpoint::url($this->config->endpoint, $suffix);
    }
}
