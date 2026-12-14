<?php
/**
 * Tests for the geographic information that objects include when they are serialized for client-side instantiation.
 *
 * @package TouchPointWP\Tests\Unit
 */

namespace tp\TouchPointWP\Tests\Unit;

use ReflectionClass;
use ReflectionProperty;
use tp\TouchPointWP\Geo;
use tp\TouchPointWP\Interfaces\hasGeo;
use tp\TouchPointWP\Involvement;
use tp\TouchPointWP\jsInstantiation;
use tp\TouchPointWP\Location;
use tp\TouchPointWP\Meeting;
use tp\TouchPointWP\Partner;
use tp\TouchPointWP\Tests\TestCase;

/**
 * Test case for jsInstantiation::jsonSerialize(), which adds a `geo` item for objects that can provide one.
 *
 * @covers \tp\TouchPointWP\jsInstantiation
 * @covers \tp\TouchPointWP\Partner::getGeo
 */
class JsInstantiation_Test extends TestCase
{
    /**
     * Makes an object that uses the jsInstantiation trait, with whatever it takes to serialize, and optionally a getGeo()
     * method that returns the given value.
     *
     * @param bool $withGetGeo Whether the object has a getGeo() method.
     * @param ?Geo $geo        What getGeo() returns.
     *
     * @return object
     */
    private static function makeSerializable(bool $withGetGeo, ?Geo $geo = null): object
    {
        if ($withGetGeo) {
            return new class($geo) {
                use jsInstantiation;

                public string $name = "Example";

                public function __construct(private ?Geo $geo) {}

                public function post_id(): int
                {
                    return 42;
                }

                public function getGeo(string $type = "unknown"): ?Geo
                {
                    return $this->geo === null ? null : new Geo($this->geo->lat, $this->geo->lng, $this->geo->human, $type);
                }

                public function getTouchPointId(): int
                {
                    return 1;
                }

                public static function getJsInstantiationString(): string
                {
                    return "Example";
                }
            };
        }

        return new class {
            use jsInstantiation;

            public string $name = "Example";

            public function post_id(): int
            {
                return 42;
            }

            public function getTouchPointId(): int
            {
                return 1;
            }

            public static function getJsInstantiationString(): string
            {
                return "Example";
            }
        };
    }

    /**
     * Makes a Partner without going through its constructor, which needs TouchPoint data.
     *
     * @param ?object $geo The partner's location.
     * @param bool    $decoupled
     *
     * @return Partner
     */
    private static function makePartner(?object $geo, bool $decoupled = false): Partner
    {
        $partner = (new ReflectionClass(Partner::class))->newInstanceWithoutConstructor();

        $set = function (string $class, string $property, $value) use ($partner) {
            $p = new ReflectionProperty($class, $property);
            if (PHP_VERSION_ID < 80100) {
                $p->setAccessible(true);
            }
            $p->setValue($partner, $value);
        };
        $set(Partner::class, 'name', "Example Partner");
        $set(Partner::class, 'geo', $geo);
        $set(Partner::class, 'decoupleLocation', $decoupled);
        $set(\tp\TouchPointWP\PostTypeCapable::class, 'post_id', 7);

        return $partner;
    }

    public function test_jsonSerialize_addsGeoWhenTheObjectHasGetGeo(): void
    {
        $item = self::makeSerializable(true, new Geo(40.5, -74.25, "Somewhere", "loc"))->jsonSerialize();

        $this->assertInstanceOf(Geo::class, $item->geo);
        $this->assertSame(40.5, $item->geo->lat);
        $this->assertSame(-74.25, $item->geo->lng);
    }

    public function test_jsonSerialize_geoIsRequestedAsKnown(): void
    {
        $item = self::makeSerializable(true, new Geo(1.0, 2.0, "Somewhere", "loc"))->jsonSerialize();

        $this->assertSame('known', $item->geo->type);
    }

    public function test_jsonSerialize_geoIsNullWhenTheObjectHasNoLocation(): void
    {
        $item = self::makeSerializable(true, null)->jsonSerialize();

        $this->assertObjectHasProperty('geo', $item);
        $this->assertNull($item->geo);
    }

    public function test_jsonSerialize_hasNoGeoItemWhenTheObjectCannotProvideGeo(): void
    {
        $item = self::makeSerializable(false)->jsonSerialize();

        $this->assertObjectNotHasProperty('geo', $item);
    }

    public function test_jsonSerialize_includesThePostId(): void
    {
        $this->assertSame(42, self::makeSerializable(false)->jsonSerialize()->post_id);
    }

    public function test_jsonSerialize_partnerIncludesItsGeo(): void
    {
        $item = self::makePartner((object)['lat' => 40.5, 'lng' => -74.25])->jsonSerialize();

        $this->assertInstanceOf(Geo::class, $item->geo);
        $this->assertSame(40.5, $item->geo->lat);
        $this->assertSame(-74.25, $item->geo->lng);
        $this->assertSame('Example Partner', $item->geo->human);
        $this->assertSame('known', $item->geo->type);
        $this->assertSame(7, $item->post_id);
    }

    public function test_jsonSerialize_partnerWithoutALocationHasNullGeo(): void
    {
        $item = self::makePartner(null)->jsonSerialize();

        $this->assertNull($item->geo);
    }

    /**
     * The `geo` item is only added if the object has a getGeo() method, so a rename of that method (as happened with
     * asGeoIFace) would quietly drop geo from every item.  Every class that can serialize for the client and can have a
     * location needs the method that jsInstantiation looks for.
     *
     * @dataProvider geoCapableClasses
     *
     * @param class-string $class
     */
    public function test_classesThatSerializeForTheClientAndHaveGeoHaveGetGeo(string $class): void
    {
        $this->assertContains(hasGeo::class, class_implements($class));
        $this->assertContains(jsInstantiation::class, array_keys(self::traitsOf($class)));
        $this->assertTrue(method_exists($class, 'getGeo'), "$class must have getGeo() for jsInstantiation to include its geo.");
    }

    public static function geoCapableClasses(): array
    {
        return [
            'Involvement' => [Involvement::class],
            'Partner'     => [Partner::class],
            'Meeting'     => [Meeting::class],
        ];
    }

    /**
     * @param class-string $class
     *
     * @return array<class-string, class-string> Traits used by the class and its parents.
     */
    private static function traitsOf(string $class): array
    {
        $traits = [];
        do {
            $traits += class_uses($class);
        } while ($class = get_parent_class($class));
        return $traits;
    }

    public function test_hasGeoInterfaceRequiresGetGeo(): void
    {
        $this->assertTrue(method_exists(hasGeo::class, 'getGeo'));
        $this->assertFalse(method_exists(hasGeo::class, 'asGeoIFace'));
    }

    /**
     * Makes a Location, whose constructor is protected.
     *
     * @param array $data Fields of the location, as they'd be stored in the Locations setting.
     *
     * @return Location
     */
    private static function makeLocation(array $data): Location
    {
        $location = (new ReflectionClass(Location::class))->newInstanceWithoutConstructor();
        $ctor     = new \ReflectionMethod(Location::class, '__construct');
        if (PHP_VERSION_ID < 80100) {
            $ctor->setAccessible(true);
        }
        $ctor->invoke($location, (object)$data);
        return $location;
    }

    public function test_locationGetGeoReturnsGeo(): void
    {
        $geo = self::makeLocation(['name' => "Main Campus", 'lat' => 40.5, 'lng' => -74.25])->getGeo('loc');

        $this->assertInstanceOf(Geo::class, $geo);
        $this->assertSame([40.5, -74.25, "Main Campus", "loc"], [$geo->lat, $geo->lng, $geo->human, $geo->type]);
    }

    public function test_locationGetGeoIsNullWithoutCoordinates(): void
    {
        $this->assertNull(self::makeLocation(['name' => "Main Campus"])->getGeo());
    }
}
