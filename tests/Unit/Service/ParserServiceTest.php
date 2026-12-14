<?php

namespace App\Tests\Unit\Service;

use App\Entity\AuditTom;
use App\Entity\AuditTomStatus;
use App\Entity\Team;
use App\Entity\Upload;
use App\Entity\User;
use App\Entity\VVT;
use App\Entity\VVTDsfa;
use App\Service\ParserService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class ParserServiceTest extends TestCase
{
    private EntityManagerInterface $em;
    private EntityRepository $repo;
    private array $persisted = [];
    private string $root;
    private $privateKey;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(EntityRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('getRepository')->willReturn($this->repo);
        $this->em->method('persist')->willReturnCallback(function ($o) {
            $this->persisted[] = $o;
        });

        // verify() reads <projectRoot>/../public.key
        $base = sys_get_temp_dir() . '/odc-parser-' . bin2hex(random_bytes(4));
        $this->root = $base . '/app';
        mkdir($this->root, 0777, true);
        $this->privateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        file_put_contents($base . '/public.key', openssl_pkey_get_details($this->privateKey)['key']);
    }

    protected function tearDown(): void
    {
        $base = dirname($this->root);
        @unlink($base . '/public.key');
        @rmdir($this->root);
        @rmdir($base);
    }

    private function service(?string $projectRoot = null): ParserService
    {
        return new ParserService($this->em, new ParameterBag(['projectRoot' => $projectRoot ?? $this->root]));
    }

    private function export(array $entry): object
    {
        return json_decode(json_encode(['entry' => $entry, 'uid' => 'u-1', 'amount' => count($entry), 'author' => 'ODC', 'version' => '1', 'table' => 'vvt']));
    }

    private function sign(object $json): object
    {
        $data = $json->entry;
        foreach (['uid', 'amount', 'author', 'version', 'table'] as $field) {
            $data[] = [$json->$field];
        }
        openssl_sign(json_encode($data), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
        $json->signature = bin2hex($signature);

        return $json;
    }

    public function testVerifyAcceptsValidSignature(): void
    {
        $json = $this->sign($this->export([['name' => 'a']]));

        $this->assertSame(1, $this->service()->verify($json));
    }

    public function testVerifyRejectsTamperedContent(): void
    {
        $json = $this->sign($this->export([['name' => 'a']]));
        $json->entry[0]->name = 'tampered';

        $this->assertSame(0, $this->service()->verify($json));
    }

    public function testVerifyRejectsTamperedMetadata(): void
    {
        $json = $this->sign($this->export([['name' => 'a']]));
        $json->author = 'someone else';

        $this->assertSame(0, $this->service()->verify($json));
    }

    public function testVerifyReturnsZeroWhenKeyIsMissingOrJsonIsIncomplete(): void
    {
        $json = $this->sign($this->export([]));

        $this->assertNotSame(1, $this->service('/nonexistent/dir')->verify($json), 'missing key must not verify');
        $this->assertSame(0, $this->service()->verify(new \stdClass()));
    }

    private function vvtEntry(array $override = []): array
    {
        return array_merge([
            'nummer' => null, 'name' => 'Newsletter', 'zweck' => 'Marketing', 'loeschfrist' => '1y', 'status' => 'Aktiv',
            'grundlage' => ['Art. 6'], 'personen' => ['Kunden'], 'datenCategorie' => ['Adresse'], 'risiko' => ['gering'],
            'beurteilungEintritt' => 1, 'beurteilungSchaden' => 2, 'informationspflicht' => 'ja', 'speicherung' => 's',
            'dsbKommentar' => 'k', 'weitergabe' => 'w', 'hinweisTom' => 't', 'dsfa' => false,
        ], $override);
    }

    private function dsfaData(): array
    {
        return ['beschreibung' => 'b', 'risiko' => 'r', 'abhilfe' => 'a', 'notwendigkeit' => 'n', 'standpunkt' => 's', 'dsbKommentar' => 'd', 'ergebnis' => 'e'];
    }

    private function persistedOf(string $class): array
    {
        return array_values(array_filter($this->persisted, fn($o) => $o instanceof $class));
    }

    public function testParseVvtCreatesProcessWithGeneratedNumberAndMissingPresets(): void
    {
        $this->repo->method('findOneBy')->willReturn(null);
        $team = new Team();
        $user = new User();
        $upload = new Upload();

        $this->assertTrue($this->service()->parseVVT($this->export([$this->vvtEntry()]), $team, $user, $upload));

        $this->assertSame(1, $upload->getAmount());
        $this->assertSame('u-1', $upload->getUId());
        $vvt = $this->persistedOf(VVT::class)[0];
        $this->assertStringStartsWith('VVT-', $vvt->getNummer());
        $this->assertSame('Newsletter', $vvt->getName());
        $this->assertSame($team, $vvt->getTeam());
        $this->assertSame($user, $vvt->getUser());
        $this->assertCount(1, $vvt->getGrundlage());
        $this->assertCount(1, $vvt->getPersonengruppen());
        $this->assertCount(1, $vvt->getKategorien());
        $this->assertCount(1, $vvt->getRisiko());
        $this->assertSame('Aktiv', $vvt->getStatus()->getName());
        $this->assertSame($team, $vvt->getGrundlage()->first()->getTeam());
        $this->assertSame([], $this->persistedOf(VVTDsfa::class));
    }

    public function testParseVvtKeepsGivenNumberAndCreatesDsfa(): void
    {
        $this->repo->method('findOneBy')->willReturn(null);
        $entry = $this->vvtEntry(['nummer' => 'VVT-7', 'dsfa' => true, 'dsfaData' => $this->dsfaData()]);

        $this->assertTrue($this->service()->parseVVT($this->export([$entry]), new Team(), new User(), new Upload()));

        $this->assertSame('VVT-7', $this->persistedOf(VVT::class)[0]->getNummer());
        $dsfa = $this->persistedOf(VVTDsfa::class)[0];
        $this->assertSame('n', $dsfa->getNotwendigkeit());
        $this->assertSame($this->persistedOf(VVT::class)[0], $dsfa->getVvt());
    }

    public function testParseVvtReusesExistingPresets(): void
    {
        $status = (new \App\Entity\VVTStatus())->setName('Aktiv');
        $this->repo->method('findOneBy')->willReturn($status);
        $entry = $this->vvtEntry(['grundlage' => [], 'personen' => [], 'datenCategorie' => [], 'risiko' => []]);

        $this->assertTrue($this->service()->parseVVT($this->export([$entry]), new Team(), new User(), new Upload()));

        $this->assertSame($status, $this->persistedOf(VVT::class)[0]->getStatus());
        $this->assertSame([], $this->persistedOf(\App\Entity\VVTStatus::class));
    }

    public function testParseVvtReturnsFalseOnMalformedInput(): void
    {
        $this->assertFalse($this->service()->parseVVT(new \stdClass(), new Team(), new User(), new Upload()));
    }

    private function auditEntry(array $override = []): array
    {
        return array_merge([
            'nummer' => null, 'frage' => 'Q?', 'bemerkung' => 'b', 'empfehlung' => 'e', 'categorie' => 'c', 'status' => 'offen', 'ziel' => ['Vertraulichkeit'],
        ], $override);
    }

    public function testParseAuditCreatesEntriesWithStatusAndGoals(): void
    {
        $this->repo->method('findOneBy')->willReturn(null);
        $team = new Team();
        $upload = new Upload();

        $this->assertTrue($this->service()->parseAudit($this->export([$this->auditEntry(), $this->auditEntry(['nummer' => 'A-1'])]), $team, new User(), $upload));

        $audits = $this->persistedOf(AuditTom::class);
        $this->assertCount(2, $audits);
        $this->assertStringStartsWith('AUDIT-', $audits[0]->getNummer());
        $this->assertSame('A-1', $audits[1]->getNummer());
        $this->assertSame('offen', $audits[0]->getStatus()->getName());
        $this->assertSame($team, $audits[0]->getZiele()->first()->getTeam());
        $this->assertSame(2, $upload->getAmount());
    }

    public function testParseAuditReusesExistingStatus(): void
    {
        $status = (new AuditTomStatus())->setName('offen');
        $this->repo->method('findOneBy')->willReturn($status);

        $this->assertTrue($this->service()->parseAudit($this->export([$this->auditEntry(['ziel' => []])]), new Team(), new User(), new Upload()));

        $this->assertSame($status, $this->persistedOf(AuditTom::class)[0]->getStatus());
    }

    public function testParseAuditReturnsFalseOnMalformedInput(): void
    {
        $this->assertFalse($this->service()->parseAudit(new \stdClass(), new Team(), new User(), new Upload()));
    }
}
