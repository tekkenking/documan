<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Drivers\LaravelAi;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * Turns documan's JSON schema into Laravel's schema builder types, for the
 * Laravel AI SDK. documan only uses objects, arrays, strings, numbers,
 * booleans, enums and descriptions, so that is all this covers.
 */
final class SchemaConverter
{
    /**
     * The top-level properties, as HasStructuredOutput::schema() returns them.
     *
     * @param array<string, mixed> $schema
     * @return array<string, Type>
     */
    public static function properties(JsonSchema $builder, array $schema): array
    {
        $required = (array) ($schema['required'] ?? []);
        $properties = [];
        foreach ((array) ($schema['properties'] ?? []) as $name => $property) {
            $type = self::type($builder, (array) $property);
            $properties[(string) $name] = in_array($name, $required, true) ? $type->required() : $type;
        }

        return $properties;
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function type(JsonSchema $builder, array $schema): Type
    {
        $type = match ($schema['type'] ?? 'string') {
            'object' => self::object($builder, $schema),
            'array' => isset($schema['items'])
                ? $builder->array()->items(self::type($builder, (array) $schema['items']))
                : $builder->array(),
            'number' => $builder->number(),
            'integer' => $builder->integer(),
            'boolean' => $builder->boolean(),
            default => $builder->string(),
        };

        if (isset($schema['enum'])) {
            $type->enum((array) $schema['enum']);
        }
        if (isset($schema['description'])) {
            $type->description((string) $schema['description']);
        }

        return $type;
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function object(JsonSchema $builder, array $schema): Type
    {
        return $builder->object(self::properties($builder, $schema))->withoutAdditionalProperties();
    }
}
