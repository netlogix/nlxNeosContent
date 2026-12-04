<?php

declare(strict_types=1);

namespace nlxNeosContent\Tests\Integration\Lifecycle;

use nlxNeosContent\NlxNeosContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Api\Acl\Role\AclRoleCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Migration\MigrationCollectionLoader;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\Framework\Plugin\KernelPluginCollection;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\User\UserCollection;

class AclRoleLifecycleTest extends TestCase
{
    use IntegrationTestBehaviour;

    private const VIEWER_ROLE_ID = '2671c4a23a53c1c742bcb105ba5450ee';
    private const EDITOR_ROLE_ID = '189f18cc42b55c642969c2b8f94d9091';

    private const VIEWER_PRIVILEGES = [
        'log_entry:create',
        'message_queue_stats:read',
        'acl_role:read',
        'category:read',
        'cms_page:read',
        'language:read',
        'locale:read',
        'media:read',
        'media_folder:read',
        'media_thumbnail:read',
        'product:read',
        'product_manufacturer:read',
        'product_media:read',
        'product_sorting:read',
        'product_stream:read',
        'property_group:read',
        'property_group_option:read',
        'sales_channel:read',
        'sales_channel_domain:read',
        'sales_channel_type:read',
        'system_config:read',
        'user:read',
        'cms_page:read',
        'neos.viewer',
        'neos:read',
        'nlx_neos_node:read',
    ];

    private const EDITOR_PRIVILEGES = [
        'log_entry:create',
        'message_queue_stats:read',
        'acl_role:read',
        'category:read',
        'cms_page:read',
        'language:read',
        'locale:read',
        'media:read',
        'media_folder:read',
        'media_thumbnail:read',
        'product:read',
        'product_manufacturer:read',
        'product_media:read',
        'product_sorting:read',
        'product_stream:read',
        'property_group:read',
        'property_group_option:read',
        'sales_channel:read',
        'sales_channel_domain:read',
        'sales_channel_type:read',
        'system_config:read',
        'user:read',
        'cms_page:create',
        'cms_page:update',
        'category:update',
        'neos.editor',
        'neos.viewer',
        'neos:edit',
        'neos:read',
        'nlx_neos_node:create',
        'nlx_neos_node:read',
        'nlx_neos_node:update',
    ];

    private Context $context;

    protected function setUp(): void
    {
        $this->context = Context::createDefaultContext();
    }

    /**
     * @return iterable<string, array{roleId: string, expectedPrivileges: list<string>}>
     */
    public static function neosRolesWithTheirPrivileges(): iterable
    {
        yield 'the Neos-Viewer role' => [
            'roleId' => self::VIEWER_ROLE_ID,
            'expectedPrivileges' => self::VIEWER_PRIVILEGES,
        ];
        yield 'the Neos-Editor role' => [
            'roleId' => self::EDITOR_ROLE_ID,
            'expectedPrivileges' => self::EDITOR_PRIVILEGES,
        ];
    }

    /**
     * @return iterable<string, array{roleId: string}>
     */
    public static function neosRoleIds(): iterable
    {
        yield 'the Neos-Viewer role' => ['roleId' => self::VIEWER_ROLE_ID];
        yield 'the Neos-Editor role' => ['roleId' => self::EDITOR_ROLE_ID];
    }

    /**
     * @param list<string> $expectedPrivileges
     */
    #[DataProvider('neosRolesWithTheirPrivileges')]
    public function testInstallCreatesAMissingRoleWithItsPrivileges(string $roleId, array $expectedPrivileges): void
    {
        $this->deleteRole($roleId);

        $this->plugin()->install($this->installContext());

        static::assertSame($expectedPrivileges, $this->privilegesOf($roleId));
    }

    #[DataProvider('neosRoleIds')]
    public function testInstallKeepsAManuallyChangedRole(string $roleId): void
    {
        $this->changePrivileges($roleId, ['custom:read']);

        $this->plugin()->install($this->installContext());

        static::assertSame(['custom:read'], $this->privilegesOf($roleId));
    }

    /**
     * @param list<string> $expectedPrivileges
     */
    #[DataProvider('neosRolesWithTheirPrivileges')]
    public function testPostUpdateResetsAManuallyChangedRole(string $roleId, array $expectedPrivileges): void
    {
        $this->changePrivileges($roleId, ['custom:read']);

        $this->plugin()->postUpdate($this->updateContext());

        static::assertSame($expectedPrivileges, $this->privilegesOf($roleId));
    }

    /**
     * @param list<string> $expectedPrivileges
     */
    #[DataProvider('neosRolesWithTheirPrivileges')]
    public function testPostUpdateRecreatesADeletedRole(string $roleId, array $expectedPrivileges): void
    {
        $this->deleteRole($roleId);

        $this->plugin()->postUpdate($this->updateContext());

        static::assertSame($expectedPrivileges, $this->privilegesOf($roleId));
    }

    public function testUninstallRemovesBothRoles(): void
    {
        $this->plugin()->uninstall($this->uninstallContext());

        static::assertSame([], $this->existingNeosRoleIds());
    }

    public function testUninstallKeepsTheUserAndItsOtherRoles(): void
    {
        $otherRoleId = $this->createRole('Shop editor');
        $userId = $this->createUserWithRoles([self::VIEWER_ROLE_ID, self::EDITOR_ROLE_ID, $otherRoleId]);

        $this->plugin()->uninstall($this->uninstallContext());

        static::assertSame([$otherRoleId], $this->roleIdsOfUser($userId));
    }

    public function testUninstallWithoutExistingRolesDoesNotThrow(): void
    {
        $this->deleteRole(self::VIEWER_ROLE_ID);
        $this->deleteRole(self::EDITOR_ROLE_ID);
        $this->expectNotToPerformAssertions();

        $this->plugin()->uninstall($this->uninstallContext());
    }

    private function deleteRole(string $roleId): void
    {
        $this->aclRoleRepository()->delete([['id' => $roleId]], $this->context);
    }

    /**
     * @param list<string> $privileges
     */
    private function changePrivileges(string $roleId, array $privileges): void
    {
        $this->aclRoleRepository()->update([['id' => $roleId, 'privileges' => $privileges]], $this->context);
    }

    private function createRole(string $name): string
    {
        $roleId = Uuid::randomHex();
        $this->aclRoleRepository()->create([['id' => $roleId, 'name' => $name, 'privileges' => []]], $this->context);

        return $roleId;
    }

    /**
     * @return list<string>
     */
    private function privilegesOf(string $roleId): array
    {
        $role = $this->aclRoleRepository()->search(new Criteria([$roleId]), $this->context)->getEntities()->first();
        static::assertNotNull($role, sprintf('ACL role %s does not exist', $roleId));

        return $role->getPrivileges();
    }

    /**
     * @return list<string>
     */
    private function existingNeosRoleIds(): array
    {
        return $this->aclRoleRepository()
            ->searchIds(new Criteria([self::VIEWER_ROLE_ID, self::EDITOR_ROLE_ID]), $this->context)
            ->getIds();
    }

    /**
     * @param list<string> $roleIds
     */
    private function createUserWithRoles(array $roleIds): string
    {
        $userId = Uuid::randomHex();
        $this->userRepository()->create([[
            'id' => $userId,
            'username' => 'neos-role-test-' . $userId,
            'firstName' => 'Neos',
            'lastName' => 'Role',
            'email' => $userId . '@example.com',
            'password' => 'shopware-password',
            'localeId' => $this->getLocaleIdOfSystemLanguage(),
            'aclRoles' => array_map(static fn (string $roleId): array => ['id' => $roleId], $roleIds),
        ]], $this->context);

        return $userId;
    }

    /**
     * @return list<string>
     */
    private function roleIdsOfUser(string $userId): array
    {
        $criteria = (new Criteria([$userId]))->addAssociation('aclRoles');
        $user = $this->userRepository()->search($criteria, $this->context)->getEntities()->first();
        static::assertNotNull($user, sprintf('User %s does not exist', $userId));

        return array_values($user->getAclRoles()?->getIds() ?? []);
    }

    /**
     * @return EntityRepository<AclRoleCollection>
     */
    private function aclRoleRepository(): EntityRepository
    {
        return static::getContainer()->get('acl_role.repository');
    }

    /**
     * @return EntityRepository<UserCollection>
     */
    private function userRepository(): EntityRepository
    {
        return static::getContainer()->get('user.repository');
    }

    private function plugin(): NlxNeosContent
    {
        $plugin = static::getContainer()->get(KernelPluginCollection::class)->get(NlxNeosContent::class);
        if (!$plugin instanceof NlxNeosContent) {
            throw new \LogicException('NlxNeosContent is not loaded in the test kernel');
        }

        return $plugin;
    }

    private function installContext(): InstallContext
    {
        return new InstallContext($this->plugin(), $this->context, $this->shopwareVersion(), '1.0.0', $this->migrations());
    }

    private function updateContext(): UpdateContext
    {
        return new UpdateContext($this->plugin(), $this->context, $this->shopwareVersion(), '1.0.0', $this->migrations(), '1.0.1');
    }

    private function uninstallContext(): UninstallContext
    {
        // keepUserData=false would drop nlx_neos_node, an implicit commit that breaks the test transaction.
        return new UninstallContext($this->plugin(), $this->context, $this->shopwareVersion(), '1.0.0', $this->migrations(), true);
    }

    private function shopwareVersion(): string
    {
        return static::getContainer()->getParameter('kernel.shopware_version');
    }

    private function migrations(): MigrationCollection
    {
        return static::getContainer()->get(MigrationCollectionLoader::class)->collect('NlxNeosContent');
    }
}
