<?php

declare(strict_types=1);

namespace RunApi\GeminiOmni\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use RunApi\Core\ClientOptions;
use RunApi\Core\Errors\ValidationException;
use RunApi\Core\Tests\Fixtures\QueueHttpClient;
use RunApi\GeminiOmni\GeminiOmniClient;
use RunApi\GeminiOmni\Models\CompletedVideoTaskResponse;
use RunApi\GeminiOmni\Models\CreateAudioResponse;
use RunApi\GeminiOmni\Models\CreateCharacterResponse;
use RunApi\GeminiOmni\Resources\CreateAudio;
use RunApi\GeminiOmni\Resources\CreateCharacter;
use RunApi\GeminiOmni\Resources\TextToVideo;

final class GeminiOmniClientTest extends TestCase
{
    public function testFlash12GenerationAndContinuation(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"source","status":"processing"}'),
            new Response(200, [], '{"id":"continued","status":"processing"}'),
            new Response(200, [], '{"id":"continued","status":"completed","videos":[{"url":"https://file.runapi.ai/full.mp4"}]}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));
        $client->textToVideo->create([
            'model' => 'gemini-omni-flash-1-2', 'prompt' => 'Edit the lighting',
            'reference_video_urls' => ['https://file.runapi.ai/source.mp4'], 'character_ids' => ['character-1'],
            'seed' => 12345, 'aspect_ratio' => 'auto']);
        $result = $client->extendVideo->run([
            'model' => 'gemini-omni-flash-1-2', 'source_task_id' => 'source', 'prompt' => 'Continue the camera move',
            'duration_seconds' => 3, 'reference_image_urls' => ['https://file.runapi.ai/reference.png']]);
        $generation = json_decode((string) $transport->requests[0]->getBody(), true, flags: JSON_THROW_ON_ERROR);
        $continuation = json_decode((string) $transport->requests[1]->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['https://file.runapi.ai/source.mp4'], $generation['reference_video_urls']);
        self::assertArrayNotHasKey('duration_seconds', $generation);
        self::assertSame('source', $continuation['source_task_id']);
        self::assertSame(3, $continuation['duration_seconds']);
        self::assertSame('/api/v1/gemini_omni/extend_video', $transport->requests[1]->getUri()->getPath());
        self::assertSame('/api/v1/gemini_omni/extend_video/continued', $transport->requests[2]->getUri()->getPath());
        self::assertSame('https://file.runapi.ai/full.mp4', $result->videos[0]->url);
    }

    public function testExposesTypedResources(): void
    {
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: new QueueHttpClient([]), maxRetries: 0));

        self::assertInstanceOf(TextToVideo::class, $client->textToVideo);
        self::assertInstanceOf(CreateAudio::class, $client->createAudio);
        self::assertInstanceOf(CreateCharacter::class, $client->createCharacter);
    }

    public function testCreatePostsCompactedBodyToCorrectPath(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"task_1"}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $task = $client->textToVideo->create([
            'model' => 'gemini-omni-text-to-video',
            'prompt' => 'A product render',
            'duration_seconds' => 4,
            'reference_image_urls' => ['https://cdn.runapi.ai/public/samples/image.jpg'],
            'audio_ids' => ['audio_1'],
            'video_list' => [['url' => 'https://cdn.runapi.ai/public/samples/video.mp4', 'start' => 0, 'ends' => 4]],
            'character_ids' => ['character_1'],
            'aspect_ratio' => '16:9',
            'output_resolution' => '720p',
            'seed' => 1,
            'callback_url' => '']);

        $body = json_decode((string) $transport->requests[0]->getBody(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('task_1', $task->id);
        self::assertSame('/api/v1/gemini_omni/text_to_video', $transport->requests[0]->getUri()->getPath());
        self::assertSame('gemini-omni-text-to-video', $body['model']);
        self::assertArrayNotHasKey('callback_url', $body);
    }

    public function testRunReturnsTypedCompletedResponseAndPreservesUnknownFields(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"task_1"}'),
            new Response(200, [], '{"id":"task_1","status":"completed","videos":[{"url":"https://file.runapi.ai/result"}],"generation_stage":"all_audios_ready","extra_field":"kept","usage":{"cost":0.05}}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $result = $client->textToVideo->run([
            'model' => 'gemini-omni-text-to-video',
            'prompt' => 'A product render',
            'duration_seconds' => 4,
            'reference_image_urls' => ['https://cdn.runapi.ai/public/samples/image.jpg'],
            'audio_ids' => ['audio_1'],
            'video_list' => [['url' => 'https://cdn.runapi.ai/public/samples/video.mp4', 'start' => 0, 'ends' => 4]],
            'character_ids' => ['character_1'],
            'aspect_ratio' => '16:9',
            'output_resolution' => '720p',
            'seed' => 1]);

        self::assertInstanceOf(CompletedVideoTaskResponse::class, $result);
        self::assertSame('https://file.runapi.ai/result', $result->videos[0]->url);
        self::assertSame('kept', $result->toArray()['extra_field']);
        self::assertSame('/api/v1/gemini_omni/text_to_video/task_1', $transport->requests[1]->getUri()->getPath());
    }

    public function testFlash11SendsFrameFieldsAnd360p(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"task_flash_1_1","status":"processing"}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $client->textToVideo->create([
            'model' => 'gemini-omni-flash-1-1',
            'prompt' => 'A paper airplane crosses from dawn into dusk',
            'duration_seconds' => 6,
            'first_frame_image_url' => 'https://cdn.runapi.ai/public/samples/first-frame.jpg',
            'last_frame_image_url' => 'https://cdn.runapi.ai/public/samples/last-frame.jpg',
            'aspect_ratio' => '16:9',
            'output_resolution' => '360p']);

        $body = json_decode((string) $transport->requests[0]->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('gemini-omni-flash-1-1', $body['model']);
        self::assertSame('https://cdn.runapi.ai/public/samples/first-frame.jpg', $body['first_frame_image_url']);
        self::assertSame('https://cdn.runapi.ai/public/samples/last-frame.jpg', $body['last_frame_image_url']);
        self::assertSame('360p', $body['output_resolution']);
    }



    public function testCompletedResponseRequiresResultFiles(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"task_1"}'),
            new Response(200, [], '{"id":"task_1","status":"completed","usage":{"cost":0.05}}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('videos is required');

        $client->textToVideo->run([
            'model' => 'gemini-omni-text-to-video',
            'prompt' => 'A product render',
            'duration_seconds' => 4,
            'reference_image_urls' => ['https://cdn.runapi.ai/public/samples/image.jpg'],
            'audio_ids' => ['audio_1'],
            'video_list' => [['url' => 'https://cdn.runapi.ai/public/samples/video.mp4', 'start' => 0, 'ends' => 4]],
            'character_ids' => ['character_1'],
            'aspect_ratio' => '16:9',
            'output_resolution' => '720p',
            'seed' => 1]);
    }


    public function testCreateAudioRunsSynchronously(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"audio":{"id":"voice_1","name":"Narrator"},"id":"sync_audio"}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $result = $client->createAudio->run([
        'model' => 'gemini-omni-audio',
        'audio_id' => 'zephyr',
        'name' => 'sample',
        'voice_description' => 'sample',
        'example_dialogue' => 'sample']);

        self::assertInstanceOf(CreateAudioResponse::class, $result);
        self::assertSame('voice_1', $result->audio?->id);
        self::assertSame('/api/v1/gemini_omni/create_audio', $transport->requests[0]->getUri()->getPath());
    }
    public function testCreateCharacterReturnsImmediateResponse(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"character":{"id":"char_1","name":"Guide","images":[{"url":"https://cdn.runapi.ai/public/samples/portrait.jpg"},{"url":"https://cdn.runapi.ai/public/samples/image.jpg"}]},"id":"sync_character"}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $result = $client->createCharacter->run([
        'model' => 'gemini-omni-character',
        'descriptions' => 'A friendly narrator wearing a blue jacket',
        'reference_image_url' => 'https://cdn.runapi.ai/public/samples/portrait.jpg',
        'body_reference_image_url' => 'https://cdn.runapi.ai/public/samples/image.jpg',
        'audio_ids' => ['audio_1'],
        'character_name' => 'Narrator']);

        self::assertInstanceOf(CreateCharacterResponse::class, $result);
        self::assertSame('char_1', $result->character?->id);
        self::assertSame('https://cdn.runapi.ai/public/samples/image.jpg', $result->character->images[1]->url);
        self::assertSame('/api/v1/gemini_omni/create_character', $transport->requests[0]->getUri()->getPath());
        $body = json_decode((string) $transport->requests[0]->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('https://cdn.runapi.ai/public/samples/image.jpg', $body['body_reference_image_url']);
    }

    public function testCreateCharacterFollowsAcceptedTaskToItsTerminalResponse(): void
    {
        $transport = new QueueHttpClient([
            new Response(202, ['Location' => '/api/v1/tasks/task_pending/result', 'Retry-After' => '0'], '{"id":"task_pending","status":"pending"}'),
            new Response(200, [], '{"id":"task_pending","status":"completed","response":{"status":200,"content_type":"application/json","headers":{},"body":{"id":"char_1","character":{"id":"char_1","name":"Guide"}}},"usage":{"cost":0.05}}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $result = $client->createCharacter->run([
            'model' => 'gemini-omni-character',
            'descriptions' => 'A friendly narrator wearing a blue jacket',
            'reference_image_url' => 'https://cdn.runapi.ai/public/samples/portrait.jpg']);

        self::assertInstanceOf(CreateCharacterResponse::class, $result);
        self::assertSame('char_1', $result->id);
        self::assertSame('char_1', $result->character?->id);
        self::assertCount(2, $transport->requests);
        self::assertSame('/api/v1/tasks/task_pending/result', $transport->requests[1]->getUri()->getPath());
    }

    public function testSecondaryResourceUsesItsOwnPath(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"audio":{"id":"voice_1","name":"Narrator"},"id":"sync_audio"}')]);
        $client = new GeminiOmniClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $client->createAudio->run([
            'model' => 'gemini-omni-audio',
            'audio_id' => 'zephyr',
            'name' => 'sample',
            'voice_description' => 'sample',
            'example_dialogue' => 'sample']);

        self::assertSame('/api/v1/gemini_omni/create_audio', $transport->requests[0]->getUri()->getPath());
    }
}
