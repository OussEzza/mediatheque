<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function createUser(string $email, array $roles = [], bool $active = true): User
    {
        $container = static::getContainer();
        $user = (new User())->setEmail($email)->setFirstName('Test')->setLastName('User')->setRoles($roles)->setActive($active);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, 'Secret123!'));
        $em = $container->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function login(string $email, string $password = 'Secret123!'): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Sign in')->form(['_username' => $email, '_password' => $password]);
        $this->client->submit($form);
    }

    public function testLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
    }

    public function testValidCredentialsLogIn(): void
    {
        $this->createUser('member@test.local');
        $this->login('member@test.local');
        self::assertResponseRedirects('/');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->createUser('member@test.local');
        $this->login('member@test.local', 'wrong');
        $this->client->followRedirect();
        self::assertSelectorExists('.flash-error');
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $this->createUser('member@test.local');
        $this->client->request('POST', '/login', ['_username' => 'member@test.local', '_password' => 'Secret123!']);
        $this->client->followRedirect();
        self::assertSelectorExists('.flash-error');
    }

    public function testDeactivatedAccountCannotSignIn(): void
    {
        $this->createUser('off@test.local', [], false);
        $this->login('off@test.local');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-error', 'deactivated');
    }

    public function testAnonymousIsRedirectedFromAccount(): void
    {
        $this->client->request('GET', '/account');
        self::assertResponseRedirects('/login');
    }

    public function testMemberCanAccessAccount(): void
    {
        $this->client->loginUser($this->createUser('member@test.local'));
        $this->client->request('GET', '/account');
        self::assertResponseIsSuccessful();
    }
}