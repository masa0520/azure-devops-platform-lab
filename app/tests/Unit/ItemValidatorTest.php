<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Item\ItemValidator;
use App\Item\ValidationFailed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ItemValidatorTest extends TestCase
{
    private ItemValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ItemValidator();
    }

    public function testCreateAcceptsValidInputAndTrimsName(): void
    {
        $item = $this->validator->forCreate(['name' => '  Widget  ', 'description' => "line 1\nline 2"]);

        self::assertSame('Widget', $item->name);
        self::assertSame("line 1\nline 2", $item->description);
    }

    public function testCreateAllowsMissingOrNullDescription(): void
    {
        self::assertNull($this->validator->forCreate(['name' => 'a'])->description);
        self::assertNull($this->validator->forCreate(['name' => 'a', 'description' => null])->description);
    }

    public function testNameLengthIsCountedInCharactersNotBytes(): void
    {
        $name = str_repeat('日', ItemValidator::NAME_MAX_LENGTH);

        self::assertSame($name, $this->validator->forCreate(['name' => $name])->name);
    }

    /**
     * @param array<string, mixed>  $input
     * @param array<string, string> $expected
     */
    #[DataProvider('invalidCreateInput')]
    public function testCreateRejectsInvalidInput(array $input, array $expected): void
    {
        try {
            $this->validator->forCreate($input);
            self::fail('Expected ValidationFailed');
        } catch (ValidationFailed $e) {
            self::assertSame($expected, $e->errors);
        }
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, string>}> */
    public static function invalidCreateInput(): iterable
    {
        yield 'missing name' => [[], ['name' => 'This field is required.']];
        yield 'name not string' => [['name' => 42], ['name' => 'Must be a string.']];
        yield 'blank name' => [['name' => '   '], ['name' => 'Must not be empty.']];
        yield 'name too long' => [['name' => str_repeat('a', 101)], ['name' => 'Must be at most 100 characters.']];
        yield 'control char in name' => [['name' => "a\tb"], ['name' => 'Must not contain control characters.']];
        yield 'description not string' => [
            ['name' => 'a', 'description' => ['x']],
            ['description' => 'Must be a string or null.'],
        ];
        yield 'description too long' => [
            ['name' => 'a', 'description' => str_repeat('a', 1001)],
            ['description' => 'Must be at most 1000 characters.'],
        ];
        yield 'control char in description' => [
            ['name' => 'a', 'description' => "bell\x07"],
            ['description' => 'Must not contain control characters.'],
        ];
        yield 'unknown field' => [['name' => 'a', 'id' => 'x'], ['id' => 'Unknown field.']];
        yield 'several errors at once' => [
            ['name' => '', 'admin' => true],
            ['admin' => 'Unknown field.', 'name' => 'Must not be empty.'],
        ];
    }

    public function testUpdateDistinguishesOmittedFromNull(): void
    {
        $nameOnly = $this->validator->forUpdate(['name' => 'b']);
        self::assertSame('b', $nameOnly->name);
        self::assertFalse($nameOnly->descriptionSet);

        $clear = $this->validator->forUpdate(['description' => null]);
        self::assertNull($clear->name);
        self::assertTrue($clear->descriptionSet);
        self::assertNull($clear->description);
    }

    public function testUpdateRequiresAtLeastOneField(): void
    {
        $this->expectException(ValidationFailed::class);
        $this->validator->forUpdate([]);
    }

    public function testUpdateRejectsNullName(): void
    {
        try {
            $this->validator->forUpdate(['name' => null]);
            self::fail('Expected ValidationFailed');
        } catch (ValidationFailed $e) {
            self::assertSame(['name' => 'Must be a string.'], $e->errors);
        }
    }
}
