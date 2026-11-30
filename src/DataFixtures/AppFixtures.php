<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\MembershipPlan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\FineReason;
use App\Enum\MediaType;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Demo data: 2 sites, 3 plans, ~260 copies, 64 accounts, open and past loans (some overdue),
 * a reservation queue, fines, a transfer, a lost and a damaged copy.
 * Deterministic (seeded) so demos and tests are reproducible.
 */
final class AppFixtures extends Fixture
{
    public const ADMIN_EMAIL = 'admin@mediatheque.test';
    public const LIBRARIAN_EMAIL = 'bibliothecaire@mediatheque.test';
    public const MEMBER_EMAIL = 'membre@mediatheque.test';
    public const ADMIN_PASSWORD = 'Admin1234!';
    public const LIBRARIAN_PASSWORD = 'Biblio1234!';
    public const MEMBER_PASSWORD = 'Membre1234!';

    private Generator $faker;
    /** @var array<string, Contributor> */
    private array $contributors = [];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $om): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2026);
        mt_srand(2026);
        $now = new \DateTimeImmutable();

        // --- Sites -----------------------------------------------------------------
        $sites = [];
        foreach ([['CV', 'Médiathèque Centre-Ville', 'Avenue Hassan II, Agadir'], ['AN', 'Médiathèque Anza', 'Boulevard du 20 Août, Anza, Agadir']] as [$code, $name, $address]) {
            $sites[] = $s = (new Site())->setCode($code)->setName($name)->setAddress($address);
            $om->persist($s);
        }

        // --- Plans (money in cents) ---------------------------------------------------
        $plans = [];
        foreach ([
            ['Découverte', 3, 14, 0, 1, 50, 0],
            ['Standard', 5, 21, 1, 3, 50, 10000],
            ['Premium', 10, 28, 2, 5, 25, 20000],
        ] as [$name, $maxLoans, $days, $renewals, $maxRes, $fee, $price]) {
            $plans[] = $p = (new MembershipPlan())->setName($name)->setMaxLoans($maxLoans)->setLoanDays($days)
                ->setMaxRenewals($renewals)->setMaxReservations($maxRes)->setLateFeePerDayCents($fee)->setYearlyPriceCents($price);
            $om->persist($p);
        }

        // --- Accounts -------------------------------------------------------------------
        $staffHash = [];
        $make = function (string $email, string $first, string $last, array $roles, string $plain) use ($om, &$staffHash): User {
            $u = (new User())->setEmail($email)->setFirstName($first)->setLastName($last)->setRoles($roles);
            $staffHash[$plain] ??= $this->hasher->hashPassword($u, $plain);
            $u->setPassword($staffHash[$plain]);
            $om->persist($u);

            return $u;
        };
        $make(self::ADMIN_EMAIL, 'Amina', 'Administratrice', [User::ROLE_ADMIN], self::ADMIN_PASSWORD)->setHomeSite($sites[0]);
        $make(self::LIBRARIAN_EMAIL, 'Youssef', 'Bibliothécaire', [User::ROLE_LIBRARIAN], self::LIBRARIAN_PASSWORD)->setHomeSite($sites[0]);
        $make('bibliothecaire.anza@mediatheque.test', 'Salma', 'Bibliothécaire', [User::ROLE_LIBRARIAN], self::LIBRARIAN_PASSWORD)->setHomeSite($sites[1]);

        /** @var list<User> $members */
        $members = [];
        for ($i = 1; $i <= 61; ++$i) {
            $email = 1 === $i ? self::MEMBER_EMAIL : sprintf('membre%02d@mediatheque.test', $i);
            $m = $make($email, $this->faker->firstName(), $this->faker->lastName(), [], self::MEMBER_PASSWORD);
            $m->setCardNumber(sprintf('ADH%05d', $i))->setPlan($plans[$i % 3 === 0 ? 2 : ($i % 2 === 0 ? 1 : 0)])
                ->setHomeSite($sites[$i % 2])
                ->setMembershipExpiresAt($now->modify(($i % 17 === 0 ? '-20 days' : '+'.mt_rand(60, 330).' days'))->setTime(0, 0));
            $m->setActive($i % 29 !== 0);
            $members[] = $m;
        }

        // --- Catalogue ------------------------------------------------------------------
        $isbnSeq = 100;
        $barcodeSeq = 1;
        /** @var list<Edition> $editions */
        $editions = [];
        /** @var list<Copy> $copies */
        $copies = [];
        $covers = CatalogData::coverUrls();
        foreach (CatalogData::works() as [$title, $type, $lang, $publisher, $year, $people, $nbEditions, $price]) {
            $work = (new Work())->setTitle($title)->setDescription($this->faker->realText(180));
            $om->persist($work);
            for ($e = 0; $e < $nbEditions; ++$e) {
                $edition = (new Edition())->setWork($work)->setTitle($title)->setLanguage($lang)->setMediaType($type)
                    ->setPublisher(0 === $e ? $publisher : $this->faker->randomElement(['Folio', 'Livre de Poche', 'Pocket', 'Gallimard', 'Hachette']))
                    ->setPublicationYear($year + $e * 7)->setReplacementPriceCents($price)
                    ->setCoverUrl($covers[$title] ?? null);
                if (MediaType::Dvd !== $type) {
                    $edition->setIsbn(CatalogData::isbn13('978207'.str_pad((string) $isbnSeq++, 6, '0', STR_PAD_LEFT)));
                }
                foreach ($people as $pos => [$name, $role]) {
                    $c = $this->contributors[$name] ??= $this->newContributor($om, $name);
                    $edition->addContribution((new Contribution())->setContributor($c)->setRole($role)->setPosition($pos));
                }
                $om->persist($edition);
                $editions[] = $edition;
                for ($k = 0, $n = mt_rand(2, 5); $k < $n; ++$k) {
                    $home = $sites[mt_rand(0, 1)];
                    $copy = (new Copy())->setEdition($edition)->setHomeSite($home)->setCurrentSite($home)
                        ->setBarcode(sprintf('MED%06d', $barcodeSeq++));
                    $om->persist($copy);
                    $copies[] = $copy;
                }
            }
        }
        $om->flush(); // ids are needed by Loan / Reservation unique keys

        // --- Circulation ----------------------------------------------------------------
        $activeMembers = array_values(array_filter($members, static fn (User $m) => $m->isActive() && $m->getMembershipExpiresAt() > $now));
        $openCount = [];
        $byEdition = [];
        foreach ($copies as $c) {
            $byEdition[$c->getEdition()->getId()][] = $c;
        }
        $lend = function (Copy $copy, User $member, \DateTimeImmutable $loanedAt) use ($om, &$openCount): Loan {
            $loan = new Loan($copy, $member, $copy->getCurrentSite() ?? $copy->getHomeSite(), $loanedAt, $loanedAt->modify('+'.$member->getPlan()->getLoanDays().' days'));
            $copy->setStatus(CopyStatus::OnLoan)->setCurrentSite(null);
            $om->persist($loan);
            $openCount[$member->getId()] = ($openCount[$member->getId()] ?? 0) + 1;

            return $loan;
        };
        $canBorrow = static fn (User $m) => ($openCount[$m->getId()] ?? 0) < $m->getPlan()->getMaxLoans();
        $pickMember = function () use ($activeMembers, &$openCount, $canBorrow): ?User {
            $pool = array_values(array_filter($activeMembers, $canBorrow));

            return $pool ? $pool[mt_rand(0, count($pool) - 1)] : null;
        };

        // Popular editions: every copy is out, with a waiting queue (demo of reservations).
        $queueEditions = [];
        foreach ($editions as $ed) {
            if (in_array($ed->getTitle(), ['Dune', 'Intouchables', "L'Arabe du futur", 'Interstellar', 'Le Petit Prince'], true) && count($queueEditions) < 6) {
                $queueEditions[] = $ed;
            }
        }
        foreach ($queueEditions as $ed) {
            foreach ($byEdition[$ed->getId()] as $copy) {
                if ($m = $pickMember()) {
                    $lend($copy, $m, $now->modify('-'.mt_rand(1, 12).' days'));
                }
            }
            $queued = [];
            for ($q = 0; $q < 3; ++$q) {
                $m = $activeMembers[mt_rand(0, count($activeMembers) - 1)];
                if (isset($queued[$m->getId()])) {
                    continue;
                }
                $queued[$m->getId()] = true;
                $om->persist(new Reservation($ed, $m, $m->getHomeSite() ?? $sites[0], $now->modify('-'.(3 - $q).' days')));
            }
        }

        // Other open loans, including overdue ones.
        $available = array_values(array_filter($copies, static fn (Copy $c) => CopyStatus::Available === $c->getStatus()));
        shuffle($available);
        foreach (array_slice($available, 0, 40) as $i => $copy) {
            if ($m = $pickMember()) {
                $days = $i % 4 === 0 ? mt_rand(30, 55) : mt_rand(1, 14); // every 4th loan is overdue
                $lend($copy, $m, $now->modify("-$days days"));
            }
        }

        // Ready reservation: a copy is on the hold shelf.
        $holdCopy = $available[41];
        $holdCopy->setStatus(CopyStatus::OnHold);
        $holder = $activeMembers[3];
        $res = new Reservation($holdCopy->getEdition(), $holder, $holdCopy->getCurrentSite(), $now->modify('-6 days'));
        $res->markReady($holdCopy, $now->modify('-1 day'), $now->modify('+6 days'));
        $om->persist($res);

        // Transfer in progress between sites.
        $transferCopy = $available[42];
        $from = $transferCopy->getCurrentSite();
        $to = $from === $sites[0] ? $sites[1] : $sites[0];
        $transferCopy->setStatus(CopyStatus::InTransit)->setCurrentSite(null);
        $transfer = new Transfer($transferCopy, $from, $to, null, $now->modify('-2 days'));
        $transfer->ship($now->modify('-1 day'));
        $om->persist($transfer);

        // Past loans (history), some late, with fines.
        for ($i = 0; $i < 160; ++$i) {
            $copy = $copies[mt_rand(0, count($copies) - 1)];
            $m = $members[mt_rand(0, count($members) - 1)];
            $loanedAt = $now->modify('-'.mt_rand(40, 320).' days');
            $loan = new Loan($copy, $m, $copy->getHomeSite(), $loanedAt, $loanedAt->modify('+'.$m->getPlan()->getLoanDays().' days'));
            $returnedAt = $loanedAt->modify('+'.mt_rand(3, $m->getPlan()->getLoanDays() + 12).' days');
            $loan->close($returnedAt, $copy->getHomeSite());
            $om->persist($loan);
            if ($late = $loan->daysLate($returnedAt)) {
                $fine = new Fine($m, $loan, FineReason::Late, $late * $m->getPlan()->getLateFeePerDayCents(), $returnedAt);
                if (mt_rand(1, 10) <= 7) {
                    $fine->markPaid($returnedAt->modify('+1 day'));
                }
                $om->persist($fine);
            }
        }

        // One lost copy and one damaged copy.
        $lost = $available[43];
        $m = $members[5];
        $loanedAt = $now->modify('-80 days');
        $lostLoan = new Loan($lost, $m, $lost->getHomeSite(), $loanedAt, $loanedAt->modify('+21 days'));
        $lostLoan->closeAsLost($now->modify('-30 days'));
        $lost->setStatus(CopyStatus::Lost)->setCurrentSite(null);
        $om->persist($lostLoan);
        $om->persist(new Fine($m, $lostLoan, FineReason::Lost, $lost->getEdition()->getReplacementPriceCents(), $now->modify('-30 days')));

        $damaged = $available[44];
        $damaged->setStatus(CopyStatus::Damaged)->setConditionNote('Pages arrachées, à réparer ou retirer.');
        $m2 = $members[6];
        $dl = new Loan($damaged, $m2, $damaged->getHomeSite(), $now->modify('-50 days'), $now->modify('-29 days'));
        $dl->close($now->modify('-28 days'), $damaged->getHomeSite());
        $om->persist($dl);
        $om->persist(new Fine($m2, $dl, FineReason::Damaged, 1500, $now->modify('-28 days')));

        $om->flush();
    }

    private function newContributor(ObjectManager $om, string $name): Contributor
    {
        $c = (new Contributor())->setName($name);
        $om->persist($c);

        return $c;
    }
}