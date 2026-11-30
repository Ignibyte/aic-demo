<?php

declare(strict_types=1);

namespace App\Chat\Entity;

use AIC\Entity\Domain\AggregateFunction;
use AIC\Entity\Domain\Comparison;
use AIC\Entity\Domain\Condition;
use AIC\Entity\Domain\EntityType;
use AIC\Entity\Domain\Field;
use AIC\Entity\Domain\FieldType;
use AIC\Entity\Domain\OwnerCondition;
use AIC\Entity\Domain\RelatedValue;
use AIC\Entity\Domain\Relation;
use AIC\Entity\Domain\RelationKind;
use App\Chat\Enum\ChatSide;
use App\Inventory\Entity\VehicleTable;
use App\Staff\Entity\StaffTable;
use InvalidArgumentException;

/**
 * The chats' entity types (#32): `chats`, keyed by `id`, each referring to the car it is about and to the member of
 * staff it went to (null for none, or once that user is removed), with its messages for the staff's list (#50). The
 * views that once said who is typing, what was sent lately and what the list shows are gone (#50): the clock's
 * cut-offs and related values say it.
 */
final readonly class ChatTable
{
    /**
     * @param VehicleTable $vehicleTable The vehicles' type, which `vehicle_id` refers to.
     * @param StaffTable   $staffTable   The users' type, which `staff_id` refers to.
     */
    public function __construct(
        private VehicleTable $vehicleTable = new VehicleTable(),
        private StaffTable $staffTable = new StaffTable(),
    ) {
    }

    /**
     * The typing times and `ended_at` are timestamps the database's clock sets, through `typing()` and `ending()`; here
     * they are read, and the typing times cleared.
     *
     * @throws InvalidArgumentException When a field or the type is malformed.
     *
     * @return EntityType The chats.
     */
    public function type(): EntityType
    {
        return new EntityType('chats', 'id', $this->fields());
    }

    /**
     * @param ChatSide $chatSide Who is typing.
     *
     * @throws InvalidArgumentException When a field or the type is malformed.
     *
     * @return EntityType The chats with that side's typing time as an UpdatedAt field, so an update through it has the
     *                    database set the time to `now()`, as AIC sets `created_at`; its status is the field written.
     */
    public function typing(ChatSide $chatSide): EntityType
    {
        return new EntityType('chats', 'id', [
            new Field('status', FieldType::Text),
            new Field($chatSide->typingColumn(), FieldType::UpdatedAt),
        ]);
    }

    /**
     * @throws InvalidArgumentException When a field or the type is malformed.
     *
     * @return EntityType The chats with `ended_at` as an UpdatedAt field, so the end has the database set it to `now()`;
     *                    the status and the typing times are the fields written.
     */
    public function ending(): EntityType
    {
        return new EntityType('chats', 'id', [
            new Field('status', FieldType::Text),
            new Field('visitor_typing_at', FieldType::Text, true),
            new Field('staff_typing_at', FieldType::Text, true),
            new Field('ended_at', FieldType::UpdatedAt),
        ]);
    }

    /**
     * The chats as the staff's list reads them (#32, #50): the chats' fields with `messages`, each chat's messages,
     * which the list reads its newest message and its unread count over as related values.
     *
     * @throws InvalidArgumentException When a field, the relation or the type is malformed.
     *
     * @return EntityType The chats, with their messages.
     */
    public function withMessages(): EntityType
    {
        $relation = new Relation('messages', RelationKind::HasMany, (new ChatMessageTable())->type(), 'chat_id');

        return new EntityType('chats', 'id', $this->fields(), false, FieldType::Integer, [$relation]);
    }

    /**
     * @throws InvalidArgumentException When a related value is malformed.
     *
     * @return list<RelatedValue> What the staff's list reads over a chat's `messages` (#50): its newest message's time
     *                            (`latest`, text, null for none) and the visitor's messages above its `staff_seen`
     *                            (`unread`).
     */
    public function summaryColumns(): array
    {
        return [
            new RelatedValue('latest', 'messages', AggregateFunction::Maximum, 'created_at'),
            new RelatedValue('unread', 'messages', AggregateFunction::Count, '', [
                new Condition('side', ChatSide::Visitor->value),
                new OwnerCondition('seq', Comparison::GreaterThan, 'staff_seen'),
            ]),
        ];
    }

    /**
     * @throws InvalidArgumentException When a field is malformed.
     *
     * @return list<Field> A chat's fields.
     */
    private function fields(): array
    {
        return [
            new Field('visitor_key', FieldType::Text),
            new Field('vehicle_id', FieldType::Reference, false, $this->vehicleTable->type()),
            new Field('car_title', FieldType::Text),
            new Field('car_path', FieldType::Text),
            new Field('staff_id', FieldType::Reference, true, $this->staffTable->type()),
            new Field('visitor_name', FieldType::Text),
            new Field('visitor_email', FieldType::Text, true),
            new Field('status', FieldType::Text),
            new Field('last_seq', FieldType::Integer),
            new Field('visitor_seen', FieldType::Integer),
            new Field('staff_seen', FieldType::Integer),
            new Field('visitor_typing_at', FieldType::Text, true),
            new Field('staff_typing_at', FieldType::Text, true),
            new Field('created_at', FieldType::CreatedAt),
            new Field('ended_at', FieldType::Text, true),
        ];
    }
}
