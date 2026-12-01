<?php

use App\Enums\Weekday;
use App\Models\ClosedRoom;
use App\Models\Course;
use App\Models\Group;
use App\Models\User;

beforeEach(function () {
    $this->travelTo('2026-11-09 08:00:00');
});

test('un administrateur peut voir la page des salles fermées', function () {
    $admin = User::factory()->admin()->create();
    ClosedRoom::factory()->create(['room' => 'Amphi B', 'reason' => 'Travaux']);

    $response = $this->actingAs($admin)->get(route('admin.closed-rooms'));

    $response->assertOk();
    $response->assertSee('Amphi B');
    $response->assertSee('Travaux');
});

test('un administrateur peut fermer une salle avec un motif', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.closed-rooms.store'), [
        'room' => 'Amphi B',
        'reason' => 'Travaux',
    ]);

    $this->assertDatabaseHas('closed_rooms', ['room' => 'Amphi B', 'reason' => 'Travaux']);
});

test('une salle fermée doit avoir un motif', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->post(route('admin.closed-rooms.store'), [
        'room' => 'Amphi B',
        'reason' => '',
    ]);

    $response->assertSessionHasErrors('reason');
    $this->assertDatabaseCount('closed_rooms', 0);
});

test('une même salle ne peut pas être fermée deux fois', function () {
    $admin = User::factory()->admin()->create();
    ClosedRoom::factory()->create(['room' => 'Amphi B']);

    $response = $this->actingAs($admin)->post(route('admin.closed-rooms.store'), [
        'room' => 'Amphi B',
        'reason' => 'Panne',
    ]);

    $response->assertSessionHasErrors('room');
    $this->assertDatabaseCount('closed_rooms', 1);
});

test('un administrateur peut rouvrir une salle', function () {
    $admin = User::factory()->admin()->create();
    $closedRoom = ClosedRoom::factory()->create();

    $this->actingAs($admin)->delete(route('admin.closed-rooms.destroy', $closedRoom));

    $this->assertDatabaseMissing('closed_rooms', ['id' => $closedRoom->id]);
});

test('un professeur ne peut pas fermer ni rouvrir une salle', function () {
    $professor = User::factory()->professor()->create();
    $closedRoom = ClosedRoom::factory()->create(['room' => 'Amphi B']);

    $this->actingAs($professor)->get(route('admin.closed-rooms'))->assertForbidden();
    $this->actingAs($professor)->post(route('admin.closed-rooms.store'), [
        'room' => 'Salle 01',
        'reason' => 'Panne',
    ])->assertForbidden();
    $this->actingAs($professor)->delete(route('admin.closed-rooms.destroy', $closedRoom))->assertForbidden();

    $this->assertDatabaseCount('closed_rooms', 1);
    $this->assertDatabaseMissing('closed_rooms', ['room' => 'Salle 01']);
});

test('un étudiant ne peut pas fermer ni rouvrir une salle', function () {
    $student = User::factory()->student()->create();
    $closedRoom = ClosedRoom::factory()->create(['room' => 'Amphi B']);

    $this->actingAs($student)->get(route('admin.closed-rooms'))->assertForbidden();
    $this->actingAs($student)->post(route('admin.closed-rooms.store'), [
        'room' => 'Salle 01',
        'reason' => 'Panne',
    ])->assertForbidden();
    $this->actingAs($student)->delete(route('admin.closed-rooms.destroy', $closedRoom))->assertForbidden();

    $this->assertDatabaseCount('closed_rooms', 1);
    $this->assertDatabaseMissing('closed_rooms', ['room' => 'Salle 01']);
});

test('un professeur ne peut pas créer un cours dans une salle fermée', function () {
    $professor = User::factory()->professor()->create();
    $group = Group::factory()->create();
    ClosedRoom::factory()->create(['room' => 'Amphi B']);

    $response = $this->actingAs($professor)->post(route('courses.store'), [
        'title' => 'Algorithmique',
        'room' => 'Amphi B',
        'day_of_week' => Weekday::Monday->value,
        'starts_at' => '08:00',
        'ends_at' => '10:00',
        'group_id' => $group->id,
    ]);

    $response->assertSessionHasErrors('room');
    $this->assertDatabaseCount('courses', 0);
});

test('un professeur ne peut pas déplacer un cours dans une salle fermée', function () {
    $professor = User::factory()->professor()->create();
    $course = Course::factory()->for($professor, 'professor')->create([
        'room' => 'Salle 01',
        'day_of_week' => Weekday::Monday,
    ]);
    ClosedRoom::factory()->create(['room' => 'Amphi B']);

    $response = $this->actingAs($professor)->put(route('courses.update', $course), [
        'title' => $course->title,
        'room' => 'Amphi B',
        'day_of_week' => Weekday::Monday->value,
        'starts_at' => '08:00',
        'ends_at' => '10:00',
        'group_id' => $course->group_id,
    ]);

    $response->assertSessionHasErrors('room');
    $this->assertDatabaseHas('courses', ['id' => $course->id, 'room' => 'Salle 01']);
});

test('un professeur peut programmer un cours dans une salle qui a été rouverte', function () {
    $admin = User::factory()->admin()->create();
    $professor = User::factory()->professor()->create();
    $group = Group::factory()->create();
    $closedRoom = ClosedRoom::factory()->create(['room' => 'Amphi B']);

    $this->actingAs($admin)->delete(route('admin.closed-rooms.destroy', $closedRoom));

    $response = $this->actingAs($professor)->post(route('courses.store'), [
        'title' => 'Algorithmique',
        'room' => 'Amphi B',
        'day_of_week' => Weekday::Monday->value,
        'starts_at' => '08:00',
        'ends_at' => '10:00',
        'group_id' => $group->id,
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertDatabaseHas('courses', ['room' => 'Amphi B']);
});
