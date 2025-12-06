<?php

namespace Tests\Unit\Services\Bodacc;

use App\Services\Bodacc\BodaccDataParser;
use PHPUnit\Framework\TestCase;

class BodaccDataParserTest extends TestCase
{
    private BodaccDataParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new BodaccDataParser();
    }

    /**
     * Test parsing of JSON content
     */
    public function test_parse_json_content_with_person()
    {
        $json = json_encode([
            'personne' => [
                'typePersonne' => 'pm',
                'numeroImmatriculation' => [
                    'numeroIdentification' => '913 274 049',
                    'codeRCS' => 'RCS',
                    'nomGreffeImmat' => 'Compiègne',
                ],
                'denomination' => 'SELARL DE CHIRURGIENS-DENTISTES DU DOCTEUR EDOUARD GONON',
                'activite' => 'Exercice de la profession de chirurgien-dentiste',
                'formeJuridique' => 'Société d\'exercice libéral à responsabilité limitée',
                'adresseSiegeSocial' => [
                    'numeroVoie' => '8b',
                    'typeVoie' => 'Place',
                    'nomVoie' => 'de l\'Ancien Hôpital',
                    'codePostal' => '60200',
                    'ville' => 'Compiègne',
                ],
            ],
            'administration' => 'Liquidateur : RONGEOT Jean André',
        ]);

        $result = $this->parser->parseAnnouncementContent($json);

        // Verify structure
        $this->assertEquals('json', $result['type']);
        $this->assertIsArray($result['persons']);
        $this->assertCount(1, $result['persons']);

        $person = $result['persons'][0];
        $this->assertEquals('Personne morale', $person['type']);
        $this->assertEquals('SELARL DE CHIRURGIENS-DENTISTES DU DOCTEUR EDOUARD GONON', $person['denomination']);
        $this->assertStringContainsString('60200', $person['address']);
        $this->assertStringContainsString('913 274 049', $person['registration']);
        $this->assertEquals('Exercice de la profession de chirurgien-dentiste', $person['activity']);

        // Verify administration
        $this->assertIsArray($result['administration']);
        $this->assertCount(1, $result['administration']);
        $this->assertEquals('Liquidateur', $result['administration'][0]['role']);
        $this->assertEquals('RONGEOT Jean André', $result['administration'][0]['name']);
    }

    /**
     * Test parsing of text content
     */
    public function test_parse_text_content()
    {
        $text = "Liquidation judiciaire\nDénomination: ACME Corp\nActivité: Commerce";

        $result = $this->parser->parseAnnouncementContent($text);

        $this->assertIsArray($result['structured_data']);
        $this->assertNotEmpty($result['structured_data']);
    }

    /**
     * Test parsing of empty content
     */
    public function test_parse_empty_content()
    {
        $result = $this->parser->parseAnnouncementContent(null);

        $this->assertEquals('empty', $result['type']);
        $this->assertEmpty($result['persons']);
        $this->assertNull($result['administration']);
    }

    /**
     * Test type detection
     */
    public function test_detect_liquidation_type()
    {
        $content = 'Liquidation judiciaire prononcée';
        $result = $this->parser->parseAnnouncementContent($content);

        $this->assertEquals('liquidation', $result['type']);
    }

    /**
     * Test type detection for judicial recovery
     */
    public function test_detect_judicial_recovery_type()
    {
        $content = 'Redressement judiciaire en cours';
        $result = $this->parser->parseAnnouncementContent($content);

        $this->assertEquals('judicial_recovery', $result['type']);
    }

    /**
     * Test type detection for safeguard
     */
    public function test_detect_safeguard_type()
    {
        $content = 'Procédure de sauvegarde initiée';
        $result = $this->parser->parseAnnouncementContent($content);

        $this->assertEquals('safeguard', $result['type']);
    }

    /**
     * Test multiple persons parsing
     */
    public function test_parse_multiple_persons()
    {
        $json = json_encode([
            'personnes' => [
                [
                    'typePersonne' => 'pm',
                    'denomination' => 'Société A',
                ],
                [
                    'typePersonne' => 'pp',
                    'nomPrenomPP' => 'Jean Dupont',
                ],
            ],
        ]);

        $result = $this->parser->parseAnnouncementContent($json);

        $this->assertCount(2, $result['persons']);
        $this->assertEquals('Personne morale', $result['persons'][0]['type']);
        $this->assertEquals('Personne physique', $result['persons'][1]['type']);
    }

    /**
     * Test generate summary
     */
    public function test_generate_summary()
    {
        $json = json_encode([
            'personne' => [
                'typePersonne' => 'pm',
                'denomination' => 'Test Company',
            ],
            'administration' => 'Liquidateur : John Doe',
        ]);

        $parsed = $this->parser->parseAnnouncementContent($json);
        $summary = $this->parser->generateSummary($parsed);

        $this->assertEquals(1, $summary['persons_count']);
        $this->assertTrue($summary['has_administration']);
        $this->assertEquals('Test Company', $summary['main_person']);
    }
}
