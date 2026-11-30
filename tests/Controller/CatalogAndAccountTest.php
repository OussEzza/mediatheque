<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\MembershipPlan;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ContributorRole;
use App\Enum\MediaType;
use App\Service\LoanService;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CatalogAndAccountTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function seedCatalog(): array
    {
        $site = (new Site())->setCode('S1')->setName('Main Library')->setAddress('Agadir');
        $plan = (new MembershipPlan())->setName('Std')->setMaxLoans(5)->setLoanDays(14)->setMaxRenewals(1)->setMaxReservations(3);
        $this->em->persist($site);
        $this->em->persist($plan);

        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $m1 = (new User())->setEmail('alice@t.local')->setFirstName('Alice')->setLastName('M')
            ->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $m1->setPassword($hasher->hashPassword($m1, 'Secret123!'));
        $m2 = (new User())->setEmail('bob@t.local')->setFirstName('Bob')->setLastName('N')
            ->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+60 days'));
        $m2->setPassword($hasher->hashPassword($m2, 'Secret123!'));
        $this->em->persist($m1);
        $this->em->persist($m2);

        $author = (new Contributor())->setName('Frank Herbert');
        $work = (new Work())->setTitle('Dune');
        $ed1 = (new Edition())->setWork($work)->setTitle('Dune')->setMediaType(MediaType::Book)->setIsbn('9782266320542');
        $ed1->addContribution((new Contribution())->setContributor($author)->setRole(ContributorRole::Author)->setPosition(0));
        $c1 = (new Copy())->setEdition($ed1)->setHomeSite($site)->setCurrentSite($site)->setBarcode('CAT001');

        $work2 = (new Work())->setTitle('Inception');
        $ed2 = (new Edition())->setWork($work2)->setTitle('Inception')->setMediaType(MediaType::Dvd);
        $c2 = (new Copy())->setEdition($ed2)->setHomeSite($site)->setCurrentSite($site)->setBarcode('CAT002');

        foreach ([$author, $work, $ed1, $c1, $work2, $ed2, $c2] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        return compact('site', 'm1', 'm2', 'ed1', 'ed2', 'c1', 'c2');
    }

    public function testHomeCatalogSearchFilterAndDetail(): void
    {
        $data = $this->seedCatalog();

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/catalogue', ['q' => 'Herbert', 'type' => 'book']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Dune');
        self::assertSelectorTextNotContains('.catalog-grid', 'Inception');

        $this->client->request('GET', '/catalogue/'.$data['ed1']->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'CAT001');
    }

    public function testMemberReserveCancelAndRenewFlow(): void
    {
        $data = $this->seedCatalog();
        $loanService = static::getContainer()->get(LoanService::class);

        // Alice borrows CAT001 so ed1 is unavailable; Alice also borrows CAT002 to test renewal
        $loanDune = $loanService->borrow($data['m1'], $data['c1'], $data['site']);
        $loanInception = $loanService->borrow($data['m1'], $data['c2'], $data['site']);

        // Bob logs in, opens Dune detail page, and reserves it
        $this->client->loginUser($data['m2']);
        $crawler = $this->client->request('GET', '/catalogue/'.$data['ed1']->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Reserve')->form();
        $this->client->submit($form);
        self::assertResponseRedirects('/account');

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Dune');
        self::assertSelectorTextContains('body', 'Queue position #1');

        // Bob cancels his reservation
        $cancelForm = $crawler->selectButton('Cancel')->form();
        $this->client->submit($cancelForm);
        self::assertResponseRedirects('/account');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'Reservation cancelled');

        // Alice logs in and renews Inception loan
        $this->client->loginUser($data['m1']);
        $crawler = $this->client->request('GET', '/account');
        $renewBtn = $crawler->filter('form[action="/account/loans/'.$loanInception->getId().'/renew"] button');
        self::assertCount(1, $renewBtn);
        $this->client->submit($renewBtn->form());
        self::assertResponseRedirects('/account');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-success', 'renewed');
    }

    public function testIdorAndCsrfProtectionOnAccountActions(): void
    {
        $data = $this->seedCatalog();
        $loanService = static::getContainer()->get(LoanService::class);
        $resService = static::getContainer()->get(ReservationService::class);

        $aliceLoan = $loanService->borrow($data['m1'], $data['c1'], $data['site']);
        $aliceRes = $resService->reserve($data['m2'], $data['ed1'], $data['site']); // Bob reserves ed1

        // Alice tries to cancel Bob's reservation -> 403
        $this->client->loginUser($data['m1']);
        $this->client->request('POST', '/account/reservations/'.$aliceRes->getId().'/cancel', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        // Bob tries to renew Alice's loan -> 403
        $this->client->loginUser($data['m2']);
        $this->client->request('POST', '/account/loans/'.$aliceLoan->getId().'/renew', ['_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);

        // Missing CSRF token on reserve -> 403
        $this->client->request('POST', '/account/reservations', [
            'edition_id' => $data['ed1']->getId(),
            'site_id' => $data['site']->getId(),
        ]);
        self::assertResponseStatusCodeSame(403);
    }
}
