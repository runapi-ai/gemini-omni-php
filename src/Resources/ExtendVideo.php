<?php

declare(strict_types=1);

namespace RunApi\GeminiOmni\Resources;

use RunApi\Core\Http\HttpClient;
use RunApi\Core\Models\TaskCreateResponse;
use RunApi\Core\RequestOptions;
use RunApi\Core\Resources\TypedConfiguredResource;
use RunApi\GeminiOmni\Models\CompletedVideoTaskResponse;
use RunApi\GeminiOmni\Models\VideoTaskResponse;

/** Flash 1.2 continuation operations returning the full combined video. */
readonly class ExtendVideo extends TypedConfiguredResource
{
    /**
     * Create a video continuation task and return immediately with a task id.
     * @param array{
     *   model: string,
     *   source_task_id: string,
     *   prompt: string,
     *   duration_seconds: int,
     *   reference_image_urls?: list<string>,
     *   callback_url?: string
     * } $params
     */
    public function create(array $params, ?RequestOptions $options = null): TaskCreateResponse
    {
        return parent::create($params, $options);
    }

    /** Fetch the current status of a video continuation task. */
    public function get(string $id, ?RequestOptions $options = null): VideoTaskResponse
    {
        $response = parent::get($id, $options);

        /** @var VideoTaskResponse $response */
        return $response;
    }

    /**
     * Create a video continuation task and poll until it completes.
     * @param array{
     *   model: string,
     *   source_task_id: string,
     *   prompt: string,
     *   duration_seconds: int,
     *   reference_image_urls?: list<string>,
     *   callback_url?: string
     * } $params
     */
    public function run(array $params, ?RequestOptions $options = null): CompletedVideoTaskResponse
    {
        $response = parent::run($params, $options);

        /** @var CompletedVideoTaskResponse $response */
        return $response;
    }

    /** Create the resource using the shared RunAPI HTTP transport. */
    public static function fromHttp(HttpClient $http): self
    {
        return new self(
            $http,
            '/api/v1/gemini_omni/extend_video',
            VideoTaskResponse::class,
            CompletedVideoTaskResponse::class,
            'extend-video',
            VideoTaskResponse::class,
            CompletedVideoTaskResponse::class,
        );
    }
}
