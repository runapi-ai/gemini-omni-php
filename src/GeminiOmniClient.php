<?php

declare(strict_types=1);

namespace RunApi\GeminiOmni;

use RunApi\Core\BaseClient;
use RunApi\Core\ClientOptions;
use RunApi\GeminiOmni\Resources\CreateAudio;
use RunApi\GeminiOmni\Resources\CreateCharacter;
use RunApi\GeminiOmni\Resources\ExtendVideo;
use RunApi\GeminiOmni\Resources\TextToVideo;

/**
 * Gemini Omni RunAPI PHP client.
 *
 * The client exposes typed model resources plus the universal `files` and
 * `account` resources.
 */
final class GeminiOmniClient extends BaseClient
{
    /** Text to video operations for Gemini Omni. */
    public readonly TextToVideo $textToVideo;
    /** Flash 1.2 video continuation operations. */
    public readonly ExtendVideo $extendVideo;
    /** Create audio operations for Gemini Omni. */
    public readonly CreateAudio $createAudio;
    /** Create character operations for Gemini Omni. */
    public readonly CreateCharacter $createCharacter;

    /** Create a Gemini Omni client with optional API key, base URL, and transport overrides. */
    public function __construct(ClientOptions $options = new ClientOptions())
    {
        parent::__construct($options);
        $this->extendVideo = ExtendVideo::fromHttp($this->http);
        $this->textToVideo = TextToVideo::fromHttp($this->http);
        $this->createAudio = CreateAudio::fromHttp($this->http);
        $this->createCharacter = CreateCharacter::fromHttp($this->http);
    }
}
