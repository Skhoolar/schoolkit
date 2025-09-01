<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Core;

use InvalidArgumentException;

class Validate
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $data[$field] ?? null;
            $fieldErrors = [];

            if (is_string($fieldRules)) {
                $fieldRules = explode('|', $fieldRules);
            }

            foreach ($fieldRules as $rule) {
                $ruleError = self::validateRule($value, $rule, $field);
                if ($ruleError !== null) {
                    $fieldErrors[] = $ruleError;
                }
            }

            if (!empty($fieldErrors)) {
                $errors[$field] = $fieldErrors;
            }
        }

        if (!empty($errors)) {
            throw new InvalidArgumentException('Validation failed: ' . json_encode($errors));
        }

        return $data;
    }

    private static function validateRule(mixed $value, string $rule, string $field): ?string
    {
        $ruleParts = explode(':', $rule, 2);
        $ruleName = $ruleParts[0];
        $ruleParam = $ruleParts[1] ?? null;

        switch ($ruleName) {
            case 'required':
                if ($value === null || $value === '' || $value === []) {
                    return "The {$field} field is required.";
                }
                break;

            case 'email':
                if ($value !== null && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return "The {$field} field must be a valid email address.";
                }
                break;

            case 'string':
                if ($value !== null && !is_string($value)) {
                    return "The {$field} field must be a string.";
                }
                break;

            case 'int':
                if ($value !== null && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    return "The {$field} field must be an integer.";
                }
                break;

            case 'numeric':
                if ($value !== null && !is_numeric($value)) {
                    return "The {$field} field must be numeric.";
                }
                break;

            case 'bool':
                if ($value !== null && !is_bool($value) && !in_array($value, ['0', '1', 0, 1, 'true', 'false'], true)) {
                    return "The {$field} field must be a boolean.";
                }
                break;

            case 'date':
                if ($value !== null && !self::isValidDate($value)) {
                    return "The {$field} field must be a valid date (YYYY-MM-DD).";
                }
                break;

            case 'datetime':
                if ($value !== null && !self::isValidDateTime($value)) {
                    return "The {$field} field must be a valid datetime (YYYY-MM-DD HH:MM:SS).";
                }
                break;

            case 'min':
                if ($ruleParam === null) {
                    throw new InvalidArgumentException('Min rule requires a parameter');
                }
                $min = (int)$ruleParam;
                if (is_string($value) && strlen($value) < $min) {
                    return "The {$field} field must be at least {$min} characters.";
                } elseif (is_numeric($value) && $value < $min) {
                    return "The {$field} field must be at least {$min}.";
                } elseif (is_array($value) && count($value) < $min) {
                    return "The {$field} field must have at least {$min} items.";
                }
                break;

            case 'max':
                if ($ruleParam === null) {
                    throw new InvalidArgumentException('Max rule requires a parameter');
                }
                $max = (int)$ruleParam;
                if (is_string($value) && strlen($value) > $max) {
                    return "The {$field} field must not exceed {$max} characters.";
                } elseif (is_numeric($value) && $value > $max) {
                    return "The {$field} field must not exceed {$max}.";
                } elseif (is_array($value) && count($value) > $max) {
                    return "The {$field} field must not have more than {$max} items.";
                }
                break;

            case 'in':
                if ($ruleParam === null) {
                    throw new InvalidArgumentException('In rule requires a parameter');
                }
                $allowedValues = explode(',', $ruleParam);
                if ($value !== null && !in_array($value, $allowedValues, true)) {
                    $allowed = implode(', ', $allowedValues);
                    return "The {$field} field must be one of: {$allowed}.";
                }
                break;

            default:
                throw new InvalidArgumentException("Unknown validation rule: {$ruleName}");
        }

        return null;
    }

    private static function isValidDate(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $date = \DateTime::createFromFormat('Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private static function isValidDateTime(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $datetime = \DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $datetime !== false && $datetime->format('Y-m-d H:i:s') === $value;
    }
}