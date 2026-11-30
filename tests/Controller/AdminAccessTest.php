<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminAccessTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function createUser(string $email, array $roles = []): User
    {
        $container = static::getContainer();
        $user = (new User())->setEmail($email)->setFirstName('Test')->setLastName('User')->setRoles($roles);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Secret123!'));
        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    public function testAnonymousIsRedirectedFromBackOffice(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login');
    }

    public function testMemberCannotAccessBackOffice(): void
    {
        $this->client->loginUser($this->createUser('member@test.local'));
        $this->client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCanAccessBackOffice(): void
    {
        $this->client->loginUser($this->createUser('librarian@test.local', [User::ROLE_LIBRARIAN]));
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Back-office');
    }

    public function testAdminCanAccessBackOffice(): void
    {
        $this->client->loginUser($this->createUser('admin@test.local', [User::ROLE_ADMIN]));
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }

    public function testLibrarianCannotAccessAdminOnlySitesCrud(): void
    {
        $this->client->loginUser($this->createUser('librarian@test.local', [User::ROLE_LIBRARIAN]));
        $this->client->request('GET', '/admin/site');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCanAccessSitesCrud(): void
    {
        $this->client->loginUser($this->createUser('admin@test.local', [User::ROLE_ADMIN]));
        $this->client->request('GET', '/admin/site');
        self::assertResponseIsSuccessful();
    }

    public function testLibrarianCanBrowseMainCrudIndexes(): void
    {
        $this->client->loginUser($this->createUser('librarian@test.local', [User::ROLE_LIBRARIAN]));
        foreach (['/admin/work', '/admin/edition', '/admin/copy', '/admin/contributor', '/admin/loan', '/admin/reservation', '/admin/transfer', '/admin/fine', '/admin/user', '/admin/circulation'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful("Failed loading $path");
        }
    }
}
