<?php

namespace App\Tests\Unit\Service;

use App\Entity\Datenweitergabe;
use App\Entity\Kontakte;
use App\Entity\Software;
use App\Entity\Team;
use App\Entity\User;
use App\Entity\VVT;
use App\Entity\VVTDatenkategorie;
use App\Form\Type\DatenweitergabeType;
use App\Form\Type\KontaktType;
use App\Form\Type\SoftwareType;
use App\Form\Type\VVTDatenkategorieType;
use App\Form\Type\VVTType;
use App\Repository\DatenweitergabeRepository;
use App\Repository\KontakteRepository;
use App\Repository\SoftwareRepository;
use App\Repository\VVTDatenkategorieRepository;
use App\Repository\VVTRepository;
use App\Service\AssistantService;
use App\Service\DatenweitergabeService;
use App\Service\SoftwareService;
use App\Service\VVTDatenkategorieService;
use App\Service\VVTService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Runs against the real config/assistant.yaml:
 * 0 software, 1 category, 2 procedure(sw 0, cat 1), 3 contact, 4 processing(sw 0, proc 2, contact 3),
 * 5 category, 6 procedure, 7 contact, 8 transfer(sw 5, proc 7, contact 8).
 */
class AssistantServiceTest extends TestCase
{
    private Session $session;
    /** @var array<string, MockObject> */
    private array $m;
    private AssistantService $service;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn(string $id, array $p = [], ?string $domain = null) => "T:$domain:$id");

        $this->m = [
            'category' => $this->createMock(VVTDatenkategorieService::class),
            'transfer' => $this->createMock(DatenweitergabeService::class),
            'software' => $this->createMock(SoftwareService::class),
            'vvt' => $this->createMock(VVTService::class),
            'contacts' => $this->createMock(KontakteRepository::class),
            'softwareRepo' => $this->createMock(SoftwareRepository::class),
            'transferRepo' => $this->createMock(DatenweitergabeRepository::class),
            'categoryRepo' => $this->createMock(VVTDatenkategorieRepository::class),
            'vvtRepo' => $this->createMock(VVTRepository::class),
            'forms' => $this->createMock(FormFactoryInterface::class),
        ];
        $this->service = new AssistantService(
            $stack, $this->m['category'], $this->m['transfer'], $this->m['software'], $this->m['vvt'],
            $this->m['contacts'], $this->m['softwareRepo'], $this->m['transferRepo'], $this->m['categoryRepo'],
            $this->m['vvtRepo'], $translator, $this->m['forms']
        );
    }

    public function testStepCountMatchesConfig(): void
    {
        $steps = Yaml::parseFile(dirname(__DIR__, 3) . '/config/assistant.yaml')['steps'];

        $this->assertSame(count($steps), $this->service->getStepCount());
    }

    public function testStepIsStoredInSessionAndClearedAgain(): void
    {
        $this->assertSame(0, $this->service->getStep());
        $this->service->setStep(3);
        $this->assertSame(3, $this->service->getStep());

        $this->service->saveToSession(1, 5);
        $this->assertTrue($this->session->has('step_1'));

        $this->service->clear();
        $this->assertSame(0, $this->service->getStep());
        $this->assertFalse($this->session->has('step_1'));
    }

    public function testPlainAndTranslatedProperties(): void
    {
        $this->assertSame(SoftwareType::class, $this->service->getPropertyForStep(0, 'type'));
        $this->assertTrue($this->service->getPropertyForStep(0, 'skip'));
        $this->assertSame('T:assistant:software.processing.title', $this->service->getPropertyForStep(0, 'title'));
        $this->assertSame('T:assistant:software.processing.info', $this->service->getPropertyForStep(0, 'info'));
        $this->assertSame('T:assistant:new.software', $this->service->getPropertyForStep(0, 'newTitle'));
        $this->assertNull($this->service->getPropertyForStep(0, 'doesNotExist'));
        $this->assertNull($this->service->getPropertyForStep(99, 'type'));
    }

    public function testReferencedStepsAreResolvedFromSession(): void
    {
        $category = new VVTDatenkategorie();
        $software = new Software();
        $contact = new Kontakte();
        $vvt = new VVT();
        $this->m['categoryRepo']->method('find')->willReturnMap([[5, null, null, $category], [6, null, null, null]]);
        $this->m['softwareRepo']->method('find')->willReturnMap([[8, null, null, $software]]);
        $this->m['contacts']->method('find')->with('3')->willReturn($contact);
        $this->m['vvtRepo']->method('find')->with('4')->willReturn($vvt);

        $this->service->saveToSession(1, [5, 6]);   // categories (unknown ids are skipped)
        $this->service->saveToSession(0, [8]);      // software
        $this->service->saveToSession(3, 3);        // contact
        $this->service->saveToSession(2, 4);        // procedure

        $this->assertSame([$category], $this->service->getPropertyForStep(2, 'category')->toArray());
        $this->assertSame([$software], $this->service->getPropertyForStep(2, 'software')->toArray());
        $this->assertSame($contact, $this->service->getPropertyForStep(4, 'contact'));
        $this->assertSame($vvt, $this->service->getPropertyForStep(4, 'procedure'));
    }

    public function testReferencedStepsWithoutSessionDataAreEmpty(): void
    {
        $this->assertCount(0, $this->service->getPropertyForStep(2, 'category'));
        $this->assertCount(0, $this->service->getPropertyForStep(2, 'software'));
        $this->assertNull($this->service->getPropertyForStep(4, 'contact'));
        $this->assertNull($this->service->getPropertyForStep(4, 'procedure'));
    }

    public function testCreateElementForSimpleSteps(): void
    {
        $team = new Team();
        $user = new User();
        $software = new Software();
        $category = new VVTDatenkategorie();
        $this->m['software']->expects($this->once())->method('newSoftware')->with($team, $user)->willReturn($software);
        $this->m['category']->expects($this->once())->method('newVVTDatenkategorie')->with($team, $user)->willReturn($category);

        $this->assertSame($software, $this->service->createElementForStep(0, $user, $team));
        $this->assertSame($category, $this->service->createElementForStep(1, $user, $team));

        $contact = $this->service->createElementForStep(3, $user, $team);
        $this->assertInstanceOf(Kontakte::class, $contact);
        $this->assertSame($team, $contact->getTeam());

        $this->assertNull($this->service->createElementForStep(99, $user, $team));
    }

    public function testCreateProcedureStepLinksSoftwareAndCategoriesFromEarlierSteps(): void
    {
        $team = new Team();
        $user = new User();
        $software = new Software();
        $category = (new VVTDatenkategorie())->setName('c');
        $vvt = new VVT();
        $this->m['vvt']->method('newVvt')->willReturn($vvt);
        $this->m['softwareRepo']->method('find')->willReturn($software);
        $this->m['categoryRepo']->method('find')->willReturn($category);
        $this->service->saveToSession(0, [1]);
        $this->service->saveToSession(1, [2]);

        $this->assertSame($vvt, $this->service->createElementForStep(2, $user, $team));
        $this->assertTrue($vvt->getSoftware()->contains($software));
        $this->assertTrue($vvt->getKategorien()->contains($category));
    }

    public function testCreateProcedureStepReusesProcedureFromSession(): void
    {
        $existing = new VVT();
        $this->m['vvtRepo']->method('find')->with('9')->willReturn($existing);
        $this->m['vvt']->expects($this->never())->method('newVvt');
        $this->service->saveToSession(6, 9);

        $this->assertSame($existing, $this->service->createElementForStep(6, new User(), new Team()));
    }

    public function testCreateTransferStepLinksContactSoftwareAndProcedure(): void
    {
        $team = new Team();
        $user = new User();
        $transfer = new Datenweitergabe();
        $software = new Software();
        $contact = new Kontakte();
        $vvt = new VVT();
        $this->m['transfer']->expects($this->once())->method('newDatenweitergabe')->with($user, 2)->willReturn($transfer);
        $this->m['softwareRepo']->method('find')->willReturn($software);
        $this->m['contacts']->method('find')->willReturn($contact);
        $this->m['vvtRepo']->method('find')->willReturn($vvt);
        $this->service->saveToSession(0, [1]);
        $this->service->saveToSession(3, 2);
        $this->service->saveToSession(2, 3);

        $this->assertSame($transfer, $this->service->createElementForStep(4, $user, $team));
        $this->assertSame($contact, $transfer->getKontakt());
        $this->assertTrue($transfer->getSoftware()->contains($software));
        $this->assertTrue($transfer->getVerfahren()->contains($vvt));
    }

    public function testCreateTransferStepReusesTransferFromSession(): void
    {
        $existing = new Datenweitergabe();
        $this->m['transferRepo']->method('find')->with('7')->willReturn($existing);
        $this->m['transfer']->expects($this->never())->method('newDatenweitergabe');
        $this->service->saveToSession(4, 7);

        $this->assertSame($existing, $this->service->createElementForStep(4, new User(), new Team()));
    }

    public function testSelectDataPerStepType(): void
    {
        $team = new Team();
        $this->m['contacts']->method('findActiveByTeam')->willReturn(['contact']);
        $this->m['softwareRepo']->method('findActiveByTeam')->willReturn(['software']);
        $this->m['vvtRepo']->method('findActiveByTeam')->willReturn(['vvt']);
        $this->m['categoryRepo']->method('findByTeam')->willReturn(['category']);

        $contact = $this->service->getSelectDataForStep(3, $team);
        $this->assertSame(['contact'], $contact['items']);
        $this->assertFalse($contact['multiple']);
        $this->assertSame('T:assistant:select.contact', $contact['label']);

        $this->assertSame(['software'], $this->service->getSelectDataForStep(0, $team)['items']);
        $this->assertSame(['vvt'], $this->service->getSelectDataForStep(2, $team)['items']);
        $this->assertSame(['category'], $this->service->getSelectDataForStep(1, $team)['items']);
        $this->assertTrue($this->service->getSelectDataForStep(1, $team)['multiple']);
        $this->assertSame([], $this->service->getSelectDataForStep(4, $team));
    }

    public function testCreateFormDelegatesByType(): void
    {
        $team = new Team();
        $form = $this->createMock(FormInterface::class);
        $transfer = new Datenweitergabe();
        $vvt = new VVT();
        $contact = new Kontakte();
        $this->m['transfer']->expects($this->once())->method('createForm')->with($transfer, $team)->willReturn($form);
        $this->m['vvt']->expects($this->once())->method('createForm')->with($vvt, $team)->willReturn($form);
        $this->m['forms']->expects($this->once())->method('create')->with(KontaktType::class, $contact)->willReturn($form);

        $this->assertSame($form, $this->service->createForm(DatenweitergabeType::class, $transfer, $team));
        $this->assertSame($form, $this->service->createForm(VVTType::class, $vvt, $team));
        $this->assertSame($form, $this->service->createForm(KontaktType::class, $contact, $team));
    }
}
