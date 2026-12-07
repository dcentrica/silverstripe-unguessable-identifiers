<?php

declare(strict_types=1);

namespace Dcentrica\UnguessableIdentifiers\Test;

use Dcentrica\UnguessableIdentifiers\Helper\IdentifierHelper;
use Dcentrica\UnguessableIdentifiers\Test\Model\TestAdmin;
use Dcentrica\UnguessableIdentifiers\Test\Model\TestChild;
use Dcentrica\UnguessableIdentifiers\Test\Model\TestController;
use Dcentrica\UnguessableIdentifiers\Test\Model\TestOwnUuid;
use Dcentrica\UnguessableIdentifiers\Test\Model\TestParent;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\FunctionalTest;

/**
 * Covers UUIDs in place of record IDs in GridField URLs, "data-id" attributes and "ID" query-string parameters.
 */
class UnguessableIdentifiersTest extends FunctionalTest
{
    protected static $fixture_file = 'UnguessableIdentifiersTest.yml';

    protected static $extra_dataobjects = [
        TestParent::class,
        TestChild::class,
        TestOwnUuid::class,
    ];

    protected static $extra_controllers = [
        TestAdmin::class,
        TestController::class,
    ];

    private TestParent $parent;

    private TestChild $child;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logInWithPermission('ADMIN');
        $this->parent = $this->objFromFixture(TestParent::class, 'parent');
        $this->child = $this->objFromFixture(TestChild::class, 'child');
    }

    public function testListShowsUuidsInPlaceOfIds(): void
    {
        $body = (string) $this->get('admin/unguessable-admin/Parents')->getBody();

        $this->assertStringContainsString(sprintf('item/%s/edit', $this->parent->UuidSegment()), $body);
        $this->assertStringContainsString(sprintf('data-id="%s"', $this->parent->UuidSegment()), $body);
        $this->assertStringNotContainsString(sprintf('item/%d/edit', $this->parent->ID), $body);
        $this->assertStringNotContainsString(sprintf('data-id="%d"', $this->parent->ID), $body);
    }

    public function testEditFormOpensByUuid(): void
    {
        $response = $this->get($this->parentLink($this->parent->UuidSegment()));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Parent record', (string) $response->getBody());
    }

    public function testEditFormByIdIsNotFound(): void
    {
        $this->assertSame(404, $this->get($this->parentLink((string) $this->parent->ID))->getStatusCode());
    }

    public function testEditFormByUnknownUuidIsNotFound(): void
    {
        $deleted = TestParent::create(['Title' => 'Deleted record']);
        $deleted->write();
        $uuid = $deleted->UuidSegment();
        $deleted->delete();

        $this->assertSame(404, $this->get($this->parentLink($uuid))->getStatusCode());
    }

    public function testNestedEditFormOpensByUuid(): void
    {
        $response = $this->get($this->childLink($this->child->UuidSegment()));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Child record', (string) $response->getBody());
        $this->assertStringNotContainsString(sprintf('item/%d/', $this->child->ID), (string) $response->getBody());
    }

    public function testNestedEditFormByIdIsNotFound(): void
    {
        $this->assertSame(404, $this->get($this->childLink((string) $this->child->ID))->getStatusCode());
    }

    public function testIdParameterResolvesUuid(): void
    {
        $response = $this->get(sprintf('unguessable-test/show?ID=%s', $this->parent->UuidSegment()));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame((string) $this->parent->ID, (string) $response->getBody());
    }

    public function testIdParameterWithIdIsNotFound(): void
    {
        $this->assertSame(404, $this->get(sprintf('unguessable-test/show?ID=%d', $this->parent->ID))->getStatusCode());
    }

    public function testConfiguredFieldClassShowsUuids(): void
    {
        Config::modify()->set(IdentifierHelper::class, 'field_classes', ['Parents' => TestParent::class]);
        $uuid = $this->parent->UuidSegment();
        $response = $this->get(sprintf('unguessable-test/field/Parents/item/%s', $uuid));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(sprintf('show?ID=%s', $uuid), (string) $response->getBody());
        $this->assertStringContainsString(sprintf('field/Parents/item/%s', $uuid), (string) $response->getBody());
    }

    public function testUnconfiguredFieldClassKeepsIds(): void
    {
        $response = $this->get(sprintf('unguessable-test/field/Parents/item/%d', $this->parent->ID));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(sprintf('field/Parents/item/%d', $this->parent->ID), (string) $response->getBody());
    }

    public function testIdParameterKeepsIdsWithoutUuidClasses(): void
    {
        Injector::inst()->registerService(
            new class extends IdentifierHelper {
                public function uuidClasses(): array
                {
                    return [];
                }
            },
            IdentifierHelper::class
        );
        $response = $this->get(sprintf('unguessable-test/show?ID=%d', $this->parent->ID));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame((string) $this->parent->ID, (string) $response->getBody());
    }

    public function testOwnUuidFieldShowsInPlaceOfIds(): void
    {
        $own = $this->ownUuid();
        $response = $this->get(sprintf('unguessable-test/field/Parents/item/%s', $own->UUID));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(sprintf('show?ID=%s', $own->UUID), (string) $response->getBody());
        $this->assertStringContainsString(sprintf('field/Parents/item/%s', $own->UUID), (string) $response->getBody());
    }

    public function testOwnUuidFieldByIdIsNotFound(): void
    {
        $own = $this->ownUuid();

        $this->assertSame(404, $this->get(sprintf('unguessable-test/field/Parents/item/%d', $own->ID))->getStatusCode());
    }

    public function testIdParameterResolvesOwnUuid(): void
    {
        $own = $this->ownUuid();
        $response = $this->get(sprintf('unguessable-test/show?ID=%s', $own->UUID));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame((string) $own->ID, (string) $response->getBody());
    }

    /**
     * Returns the fixture record which holds its own UUID, with its class configured to use it in URLs
     * and listed by the "Parents" GridField.
     */
    private function ownUuid(): TestOwnUuid
    {
        Config::modify()->set(IdentifierHelper::class, 'uuid_fields', [TestOwnUuid::class => 'UUID']);
        Config::modify()->set(IdentifierHelper::class, 'field_classes', ['Parents' => TestOwnUuid::class]);

        return $this->objFromFixture(TestOwnUuid::class, 'own');
    }

    private function parentLink(string $identifier): string
    {
        return sprintf('admin/unguessable-admin/Parents/EditForm/field/Parents/item/%s/edit', $identifier);
    }

    private function childLink(string $identifier): string
    {
        return sprintf(
            'admin/unguessable-admin/Parents/EditForm/field/Parents/item/%s/ItemEditForm/field/Children/item/%s/edit',
            $this->parent->UuidSegment(),
            $identifier
        );
    }
}
