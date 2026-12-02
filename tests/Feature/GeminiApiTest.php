<?php

namespace Tests\Feature;

use App\Services\ApiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class GeminiApiTest extends TestCase
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini_key' => 'test-key']);
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::disk('local')->put('referencias.txt', 'Material para revisão');
    }

    public function test_question_generation_uses_the_current_model_with_a_compatible_payload(): void
    {
        Http::fake([
            self::URL.'/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [
                    ['thought' => true, 'text' => 'Parte interna'],
                    ['text' => '[{"nm_topico":"Banco de dados",'],
                    ['text' => '"ds_enunciado":"O que é uma chave primária?"}]'],
                ]]]],
            ]),
        ]);

        $resultado = app(ApiService::class)->gerarQuestoes(
            Storage::disk('local')->path('referencias.txt'),
            ['Banco de dados'],
            1,
            ['Banco de dados' => 1]
        );

        $this->assertSame('O que é uma chave primária?', $resultado[0]['ds_enunciado']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) =>
            $request->method() === 'POST'
            && $request->url() === self::URL.'/models/gemini-3.5-flash-lite:generateContent'
            && $request->hasHeader('x-goog-api-key', 'test-key')
            && $request['contents'][0]['parts'][0]['inline_data']['data'] === base64_encode('Material para revisão')
            && str_contains($request['contents'][0]['parts'][1]['text'], '{"Banco de dados":1}')
            && $request['generationConfig']['responseMimeType'] === 'application/json'
            && !isset($request['generationConfig']['thinkingConfig'])
        );
    }

    public function test_a_missing_model_falls_back_to_a_current_model_with_generate_content_support(): void
    {
        config(['services.gemini_model' => 'models/gemini-2.5-flash-lite']);
        Http::fake([
            self::URL.'/models/gemini-2.5-flash-lite:generateContent' => Http::response([], 404),
            self::URL.'/models?pageSize=1000' => Http::response(['models' => [
                ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.6-flash-lite', 'supportedGenerationMethods' => ['countTokens']],
                ['name' => 'models/gemini-3.7-flash-lite-preview', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.5-flash-lite', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/gemini-3.8-flash', 'supportedGenerationMethods' => ['generateContent']],
            ]]),
            self::URL.'/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [
                    ['text' => '[{"nm_topico":"Banco de dados","ds_descricao":"Modelagem"}]'],
                ]]]],
            ]),
        ]);

        $topicos = app(ApiService::class)->extrairTopicos(Storage::disk('local')->path('referencias.txt'));

        $this->assertSame([['nm_topico' => 'Banco de dados', 'ds_descricao' => 'Modelagem']], $topicos);
        Http::assertSentCount(3);
    }

    public function test_quota_errors_are_reported_without_exposing_the_provider_response(): void
    {
        Http::fake([
            self::URL.'/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'error' => ['message' => 'Quota info for test-key'],
            ], 429),
            self::URL.'/models?pageSize=1000' => Http::response(['models' => []]),
        ]);

        try {
            app(ApiService::class)->extrairTopicos(Storage::disk('local')->path('referencias.txt'));
            $this->fail('A chamada deveria informar que a cota foi atingida.');
        } catch (RuntimeException $erro) {
            $this->assertStringContainsString('HTTP 429, gemini-3.5-flash-lite', $erro->getMessage());
            $this->assertStringContainsString('cota', $erro->getMessage());
            $this->assertStringNotContainsString('test-key', $erro->getMessage());
        }

        Http::assertSentCount(2);
    }
}
