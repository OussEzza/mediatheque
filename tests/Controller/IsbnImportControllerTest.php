<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class IsbnImportControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function createUser(string $email, array $roles = []): User
    {
        $c = static::getContainer();
        $u = (new User())->setEmail($email)->setFirstName('T')->setLastName('U')->setRoles($roles);
        $u->setPassword($c->get(UserPasswordHasherInterface::class)->hashPassword($u, 'Secret123!'));
        $em = $c->get(EntityManagerInterface::class);
        $em->persist($u);
        $em->flush();

        return $u;
    }

    public function testMemberIsForbidden(): void
    {
        $this->client->loginUser($this->createUser('m@imp.local'));
        $this->client->request('GET', '/admin/import-isbn');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCanViewPageAndInvalidIsbnShowsReport(): void
    {
        $this->client->loginUser($this->createUser('lib@imp.local', [User::ROLE_LIBRARIAN]));
        $crawler = $this->client->request('GET', '/admin/import-isbn');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Fetch & Import')->form(['single_isbn' => 'invalid-isbn']);
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'invalid');
    }

    public function testInvalidCsrfIsRejected(): void
    {
        $this->client->loginUser($this->createUser('lib2@imp.local', [User::ROLE_LIBRARIAN]));
        $this->client->request('POST', '/admin/import-isbn', ['_token' => 'bad', 'single_isbn' => '9780140328721']);
        self::assertResponseStatusCodeSame(403);
    }
}
