<?php

declare(strict_types=1);

namespace App\Item;

/**
 * Strict input validation: unknown fields are rejected rather than ignored,
 * so client typos surface immediately and mass-assignment is impossible.
 */
final class ItemValidator
{
    public const NAME_MAX_LENGTH = 100;
    public const DESCRIPTION_MAX_LENGTH = 1000;
    private const ALLOWED_FIELDS = ['name', 'description'];

    /**
     * @param array<string, mixed> $input
     *
     * @throws ValidationFailed
     */
    public function forCreate(array $input): NewItem
    {
        $errors = $this->unknownFields($input);

        $name = null;
        if (!array_key_exists('name', $input)) {
            $errors['name'] = 'This field is required.';
        } else {
            $name = $this->name($input['name'], $errors);
        }

        $description = array_key_exists('description', $input)
            ? $this->description($input['description'], $errors)
            : null;

        if ($errors !== [] || $name === null) {
            throw new ValidationFailed($errors);
        }

        return new NewItem($name, $description);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @throws ValidationFailed
     */
    public function forUpdate(array $input): ItemChanges
    {
        $errors = $this->unknownFields($input);

        if ($input === []) {
            $errors['_'] = 'At least one field must be provided.';
        }

        $name = array_key_exists('name', $input) ? $this->name($input['name'], $errors) : null;
        $descriptionSet = array_key_exists('description', $input);
        $description = $descriptionSet ? $this->description($input['description'], $errors) : null;

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }

        return new ItemChanges($name, $descriptionSet, $description);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, string>
     */
    private function unknownFields(array $input): array
    {
        $errors = [];
        foreach (array_keys($input) as $field) {
            if (!in_array($field, self::ALLOWED_FIELDS, true)) {
                $errors[(string) $field] = 'Unknown field.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string, string> $errors
     */
    private function name(mixed $value, array &$errors): ?string
    {
        if (!is_string($value)) {
            $errors['name'] = 'Must be a string.';

            return null;
        }

        $name = trim($value);
        if ($name === '') {
            $errors['name'] = 'Must not be empty.';
        } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            $errors['name'] = sprintf('Must be at most %d characters.', self::NAME_MAX_LENGTH);
        } elseif (preg_match('/\p{Cc}/u', $name) === 1) {
            $errors['name'] = 'Must not contain control characters.';
        } else {
            return $name;
        }

        return null;
    }

    /**
     * @param array<string, string> $errors
     */
    private function description(mixed $value, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            $errors['description'] = 'Must be a string or null.';

            return null;
        }
        if (mb_strlen($value) > self::DESCRIPTION_MAX_LENGTH) {
            $errors['description'] = sprintf('Must be at most %d characters.', self::DESCRIPTION_MAX_LENGTH);

            return null;
        }
        // Newlines and tabs are allowed; other control characters are not.
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            $errors['description'] = 'Must not contain control characters.';

            return null;
        }

        return $value;
    }
}
