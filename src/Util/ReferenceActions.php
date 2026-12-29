<?php

use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBInt;
use SilverStripe\ORM\FieldType\DBVarchar;

/**
 * The references of a record: added, corrected and removed, for whoever offers it (a page, a tool). Whoever may edit the record
 * may change its references: the current member is asked. Each change is saved whole or not at all, and what is refused throws ValidationException.
 * Values come in as fields() describes them, and every answer is plain data, ready for JSON.
 */
class ReferenceActions {

    /**
     * Adds a reference, unless the record has one that says the same
     *
     * @return array ['Added' => whether it was added, 'Reference' => its values]
     */
    public static function add(string $class, int $id, array $values): array {
        $new = Reference::create(self::given($values));
        if (!$new->validate()->isValid()) {
            throw new ValidationException($new->validate());
        }

        return self::change($class, $id, function ($record) use ($new) {
            foreach ($record->References()->sort('ID') as $one) {
                if (['ID' => 0] + self::values($one) === self::values($new)) {
                    return ['Added' => false, 'Reference' => self::values($one)];
                }
            }
            $record->References()->add($new);

            return ['Added' => true, 'Reference' => self::values($new)];
        });
    }

    /**
     * Changes the values given, and no other; an empty one clears its field
     *
     * @return array ['Was' => its values, 'Now' => its values]
     */
    public static function update(string $class, int $id, int $referenceID, array $values): array {
        $values = self::given($values);
        if (!$values) {
            throw new ValidationException('Nothing to change: give a field of the reference.');
        }

        return self::change($class, $id, function ($record) use ($referenceID, $values) {
            $reference = self::one($record, $referenceID);
            $was = self::values($reference);
            $reference->update($values)->write();

            return ['Was' => $was, 'Now' => self::values($reference)];
        });
    }

    /** Deletes a reference: ['Removed' => what its values were] */
    public static function remove(string $class, int $id, int $referenceID): array {
        return self::change($class, $id, function ($record) use ($referenceID) {
            $reference = self::one($record, $referenceID);
            $was = self::values($reference);
            $reference->delete();

            return ['Removed' => $was];
        });
    }

    /** The references of a record, oldest first: none where its page would not open for the current member */
    public static function of(DataObject $record): array {
        $seen = $record->hasMethod('canPublicView') ? $record->canPublicView() : $record->canView();

        return $seen ? array_map([self::class, 'values'], $record->References()->sort('ID')->toArray()) : [];
    }

    /** What a field takes, as JSON Schema: 'required' on the ones a new reference needs, and null for an empty one */
    public static function fields(bool $new = true): array {
        $fields = [];
        foreach (Reference::config()->get('editable_fields') as $name) {
            $field = Reference::singleton()->dbObject($name);
            $fields[$name] = match (true) {
                $field instanceof DBInt => ['type' => ['integer', 'null'], 'minimum' => 1],
                $field instanceof DBVarchar => ['type' => ['string', 'null'], 'maxLength' => $field->getSize()],
                default => ['type' => ['string', 'null']],
            };
        }
        $fields['Name'] = ['type' => 'string', 'required' => $new, 'minLength' => 1] + $fields['Name'];

        return $fields;
    }

    /** The ID and the fields of a reference that say something: no page is kept as 0 */
    private static function values(Reference $reference): array {
        $values = ['ID' => (int) $reference->ID];
        foreach (Reference::config()->get('editable_fields') as $name) {
            $values[$name] = $name === 'Page' ? ((int) $reference->Page ?: null) : (string) $reference->$name;
        }

        return array_filter($values, fn($value) => $value !== null && $value !== '');
    }

    /** The fields of a reference among the values: text trimmed, and null where empty */
    private static function given(array $values): array {
        return array_map(fn($value) => match (true) {
            is_array($value) => throw new ValidationException('Each field must be one value, not a list.'),
            is_string($value) => trim($value) === '' ? null : trim($value),
            default => $value,
        }, array_intersect_key($values, array_flip(Reference::config()->get('editable_fields'))));
    }

    /** Runs a change on a record that the current member may edit */
    private static function change(string $class, int $id, callable $change) {
        if (!is_subclass_of($class, DataObject::class) || !$class::has_extension(ReferenceExtension_Many::class)) {
            throw new ValidationException('No such record.');
        }
        $result = null;
        DB::get_conn()->withTransaction(function () use ($class, $id, $change, &$result) {
            // Two calls at once go one after the other: a write that changes nothing holds the record's row, or the whole
            // database where it has no row locks, on every engine. It comes first, so that the record, who may edit it and
            // its references are read as they are now, and stay so
            $table = DataObject::getSchema()->baseDataTable($class);
            DB::prepared_query("UPDATE \"{$table}\" SET \"ClassName\" = \"ClassName\" WHERE \"ID\" = ?", [$id]);
            $record = DataObject::get($class)->byID($id);
            if (!$record || !$record->canView()) {
                throw new ValidationException('No such record.');
            }
            if (!$record->canEdit()) {
                throw new ValidationException('The member may not edit this record.');
            }
            $result = $change($record);
        });

        return $result;
    }

    /** The record's reference of this ID */
    private static function one(DataObject $record, int $id): Reference {
        $reference = $record->References()->byID($id);
        if (!$reference) {
            throw new ValidationException('This record has no reference with this ReferenceID. Read the record again.');
        }

        return $reference;
    }
}
