<?php

namespace Chyrp\Tests\Unit;

use Chyrp\Tests\UnitTestCase;

final class ModelRelationshipTest extends UnitTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__."/../src/twig_stubs.php";
        self::load("class/Model.php");
    }

    public function testModelAndConditionReadFieldsFromTheOwner(): void
    {
        $owner = new #[\AllowDynamicProperties] class extends \Model {
            public $id = 7;
            public $parent_id = 42;
            public $related_model = RelatedRecord::class;
        };
        $owner->belongs_to["parent"] = [
            "model" => "(related_model)",
            "where" => ["id" => "(parent_id)"]
        ];
        $owner->has_many["children"] = $owner->has_one["child"] = [
            "model" => "(related_model)",
            "where" => ["owner_id" => "(id)"]
        ];

        $this->assertSame(["id" => 42], $owner->parent->where);
        $this->assertSame(["owner_id" => 7], $owner->children[0]->where);
        $this->assertSame(["owner_id" => 7], $owner->child->where);
    }
}

final class RelatedRecord
{
    public array $where;

    public function __construct($id, array $options)
    {
        $this->where = $options["where"];
    }

    public static function find(array $options): array
    {
        return [new self(null, $options)];
    }
}
