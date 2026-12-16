<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class NurseryItemImageStorage
{
    /**
     * @return array{image_path: ?string, image_public_id: ?string, image_url: ?string}
     */
    public function upload(UploadedFile $file, int $nurseryId): array
    {
        if (app()->environment('local', 'testing')) {
            $imagePath = $file->storePublicly('nursery-items/'.$nurseryId, 'public');

            if ($imagePath === false) {
                throw new RuntimeException('Nursery item image could not be saved locally.');
            }

            return [
                'image_path' => $imagePath,
                'image_public_id' => null,
                'image_url' => null,
            ];
        }

        $credentials = $this->credentials();
        $timestamp = now()->timestamp;
        $publicId = Str::uuid()->toString();
        $parameters = [
            'folder' => 'nursery-items/'.$nurseryId,
            'public_id' => $publicId,
            'timestamp' => $timestamp,
            'transformation' => 'w_800,q_auto,f_auto',
        ];
        $fileContents = file_get_contents($file->getRealPath());

        if ($fileContents === false) {
            throw new RuntimeException('The uploaded image could not be read.');
        }

        try {
            $response = Http::timeout(30)
                ->attach(
                    'file',
                    $fileContents,
                    $file->getClientOriginalName(),
                    ['Content-Type' => $file->getMimeType() ?? 'application/octet-stream'],
                )
                ->post($this->endpoint($credentials['cloud_name'], 'upload'), [
                    ...$parameters,
                    'api_key' => $credentials['api_key'],
                    'signature' => $this->signature($parameters, $credentials['api_secret']),
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Cloudinary image upload could not connect.', previous: $exception);
        }

        if ($response->failed()) {
            throw new RuntimeException('Cloudinary rejected the image upload. Check the Cloudinary credentials and upload configuration.');
        }

        $result = $response->json();

        if (! is_array($result) || ! isset($result['public_id'], $result['secure_url'])) {
            throw new RuntimeException('Cloudinary returned an incomplete image upload response.');
        }

        return [
            'image_path' => null,
            'image_public_id' => $result['public_id'],
            'image_url' => $result['secure_url'],
        ];
    }

    public function delete(?string $publicId, ?string $imagePath): void
    {
        if ($publicId === null || $publicId === '') {
            if ($imagePath !== null && $imagePath !== '') {
                Storage::disk('public')->delete($imagePath);
            }

            return;
        }

        try {
            $credentials = $this->credentials();
        } catch (RuntimeException) {
            Log::warning('Cloudinary image could not be deleted because credentials are unavailable.', ['public_id' => $publicId]);

            return;
        }
        $timestamp = now()->timestamp;
        $parameters = [
            'public_id' => $publicId,
            'timestamp' => $timestamp,
        ];

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post($this->endpoint($credentials['cloud_name'], 'destroy'), [
                    ...$parameters,
                    'api_key' => $credentials['api_key'],
                    'signature' => $this->signature($parameters, $credentials['api_secret']),
                ]);
        } catch (ConnectionException) {
            Log::warning('Cloudinary image deletion could not connect.', ['public_id' => $publicId]);

            return;
        }

        if ($response->failed() || ! in_array($response->json('result'), ['ok', 'not found'], true)) {
            Log::warning('Cloudinary did not confirm image deletion.', [
                'public_id' => $publicId,
                'status' => $response->status(),
            ]);
        }
    }

    /**
     * @return array{cloud_name: string, api_key: string, api_secret: string}
     */
    private function credentials(): array
    {
        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        if (! is_string($cloudName) || $cloudName === ''
            || ! is_string($apiKey) || $apiKey === ''
            || ! is_string($apiSecret) || $apiSecret === '') {
            throw new RuntimeException('Cloudinary is not configured. Set CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, and CLOUDINARY_API_SECRET.');
        }

        return [
            'cloud_name' => $cloudName,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
        ];
    }

    private function endpoint(string $cloudName, string $action): string
    {
        return "https://api.cloudinary.com/v1_1/{$cloudName}/image/{$action}";
    }

    /**
     * @param  array<string, int|string>  $parameters
     */
    private function signature(array $parameters, string $apiSecret): string
    {
        ksort($parameters);

        $signedParameters = collect($parameters)
            ->map(fn (int|string $value, string $key): string => "{$key}={$value}")
            ->implode('&');

        return sha1($signedParameters.$apiSecret);
    }
}
