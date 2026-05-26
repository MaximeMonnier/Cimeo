<?php

namespace Tests\Unit\Services;

use App\Http\Integrations\Claude\ClaudeConnector;
use App\Http\Integrations\Claude\Requests\ExtractMaEntitiesRequest;
use App\Services\MaNews\MaNewsExtractor;
use Mockery;
use Mockery\MockInterface;
use Saloon\Http\Response;
use Tests\TestCase;

class MaNewsExtractorTest extends TestCase
{
    private MockInterface $connector;
    private MaNewsExtractor $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connector = Mockery::mock(ClaudeConnector::class);
        $this->service = new MaNewsExtractor($this->connector);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_extractBatch_parse_le_json_avec_balises_markdown_et_normalise_les_champs_optionnels(): void
    {
        $response = $this->mockSuccessfulResponse(<<<'JSON'
```json
[
  {
    "is_relevant": true,
    "type_operation": "acquisition",
    "montant_euros": 1250000
  }
]
```
JSON);

        $this->connector
            ->shouldReceive('send')
            ->once()
            ->with(Mockery::type(ExtractMaEntitiesRequest::class))
            ->andReturn($response);

        $results = $this->service->extractBatch([
            ['titre' => 'Article 1', 'resume' => 'Résumé 1'],
        ]);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['is_relevant']);
        $this->assertSame('acquisition', $results[0]['type_operation']);
        $this->assertSame(1250000, $results[0]['montant_euros']);
        $this->assertNull($results[0]['acheteur']);
        $this->assertNull($results[0]['cible']);
        $this->assertNull($results[0]['ville']);
    }

    public function test_extractBatch_borne_les_resultats_a_la_taille_du_chunk(): void
    {
        $response = $this->mockSuccessfulResponse(json_encode([
            ['is_relevant' => true, 'type_operation' => 'acquisition'],
            ['is_relevant' => false, 'type_operation' => null],
            ['is_relevant' => true, 'type_operation' => 'fusion'],
        ], JSON_THROW_ON_ERROR));

        $this->connector
            ->shouldReceive('send')
            ->once()
            ->with(Mockery::type(ExtractMaEntitiesRequest::class))
            ->andReturn($response);

        $results = $this->service->extractBatch([
            ['titre' => 'Article 1', 'resume' => 'Résumé 1'],
            ['titre' => 'Article 2', 'resume' => 'Résumé 2'],
        ]);

        $this->assertCount(2, $results);
        $this->assertTrue($results[0]['is_relevant']);
        $this->assertFalse($results[1]['is_relevant']);
    }

    private function mockSuccessfulResponse(string $text): Response
    {
        $response = Mockery::mock(Response::class);
        $response->shouldReceive('successful')->andReturn(true);
        $response->shouldReceive('json')->andReturnUsing(
            static function (string $key, mixed $default = null) use ($text): mixed {
                return match ($key) {
                    'content.0.text'      => $text,
                    'usage.input_tokens'  => 100,
                    'usage.output_tokens' => 25,
                    default               => $default,
                };
            }
        );

        return $response;
    }
}
