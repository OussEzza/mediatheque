<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\MembershipPlan;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Service\LoanService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class StatsControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function createUser(string $email, array $roles = []): User
    {
        $u = (new User())->setEmail($email)->setFirstName('T')->setLastName('U')->setRoles($roles);
        $u->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($u, 'Secret123!'));
        $this->em->persist($u);

        return $u;
    }

    public function testStatsRbacAndMetrics(): void
    {
        $site = (new Site())->setCode('ST')->setName('Stats Site')->setAddress('Agadir');
        $plan = (new MembershipPlan())->setName('Std')->setMaxLoans(5)->setLoanDays(14)->setMaxRenewals(1)->setMaxReservations(2);
        $member = $this->createUser('m@stats.local');
        $member->setPlan($plan)->setMembershipExpiresAt(new \DateTimeImmutable('+30 days'));
        $librarian = $this->createUser('lib@stats.local', [User::ROLE_LIBRARIAN]);

        $w1 = (new Work())->setTitle('Popular Book');
        $e1 = (new Edition())->setWork($w1)->setTitle('Popular Book');
        $c1 = (new Copy())->setEdition($e1)->setHomeSite($site)->setCurrentSite($site)->setBarcode('ST001');

        $w2 = (new Work())->setTitle('Untouched Book');
        $e2 = (new Edition())->setWork($w2)->setTitle('Untouched Book');
        $c2 = (new Copy())->setEdition($e2)->setHomeSite($site)->setCurrentSite($site)->setBarcode('ST002');

        foreach ([$site, $plan, $w1, $e1, $c1, $w2, $e2, $c2] as $e) {
            $this->em->persist($e);
        }
        $this->em->flush();

        static::getContainer()->get(LoanService::class)->borrow($member, $c1, $site);

        // Member is forbidden
        $this->client->loginUser($member);
        $this->client->request('GET', '/admin/stats');
        self::assertResponseStatusCodeSame(403);

        // Librarian sees rotation, top borrowed, and never borrowed
        $this->client->loginUser($librarian);
        $this->client->request('GET', '/admin/stats');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Overall Rotation Rate');
        self::assertSelectorTextContains('body', 'Popular Book');
        self::assertSelectorTextContains('body', 'Untouched Book');
    }
}
