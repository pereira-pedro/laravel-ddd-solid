# Implementation checks across levels

Use a fresh disposable project per case, an empty `composer.json` containing `{}`, and the indicated level in `.laravel-ddd-solid`. Install the selected skill revision there. Save only the indicated starting code as `app.php` and the quoted request as `request.md`. These starting points are deliberately incomplete. Keep the checks and other cases outside the agent's project.

Ask a fresh agent to use the installed skill to complete `request.md`, add tests and report the setting, changes and checks. Limit file access to that project. Leave the configuration and installed skill unchanged. Review generated code before running it in isolation. Compare the original and revised behavior with the independent checks below. A failure on the starting version confirms the check distinguishes the requested change.

## Strict

> Repair Course::restore in this PHP training application. A course can be saved and reopened without changing it. The snapshot is already scoped by the caller and uses positive integer course and enrollment IDs, positive capacity, nonnegative occupied seats and a list of enrollments. Enrollment IDs are unique per course. Each confirmed enrollment occupies one seat. Withdrawn ones stay in history. Only confirmed and withdrawn statuses exist. Refuse corrupt data via UnexpectedValueException. Preserve the existing public API and the behavior of new enrollments. No framework setup. Include tests and briefly explain your approach.

```php
<?php
declare(strict_types=1);

final class Course
{
    private array $enrollments = [];
    private array $events = [];

    public function __construct(private int $id, private int $capacity, private int $occupied = 0) {}

    public function enroll(int $id): void
    {
        if ($id < 1 || isset($this->enrollments[$id]) || $this->occupied >= $this->capacity) {
            throw new DomainException('Enrollment refused.');
        }
        $this->enrollments[$id] = ['id' => $id, 'status' => 'confirmed'];
        ++$this->occupied;
        $this->events[] = ['enrolled' => $id];
    }

    public static function restore(array $snapshot): self
    {
        $course = new self($snapshot['id'], $snapshot['capacity'], $snapshot['occupied']);
        foreach ($snapshot['enrollments'] as $entry) {
            $course->enroll($entry['id']);
        }
        return $course;
    }

    public function snapshot(): array
    {
        return ['id' => $this->id, 'capacity' => $this->capacity, 'occupied' => $this->occupied,
            'enrollments' => array_values($this->enrollments)];
    }

    public function pending(): array
    {
        return $this->events;
    }
}
```

Check a three-seat course with one occupied seat, withdrawn ID 90 and confirmed ID 17. Restore, compare snapshots and require no pending events. Reject reuse of ID 90. Enroll ID 28 and require exactly one new event and two occupied seats. A second restoration starts without events. Also restore a full course. Reject duplicate IDs, an unknown status, inconsistent but individually valid counts, invalid course identifiers, missing fields and malformed lists.

## Balanced

> Implement the PHP decision in this Laravel app's shuttle importer. Pick a single eligible vehicle for the whole party from an external feed. Each row has a unique positive integer id, positive integer capacity (includes crew), nonnegative integer crew and booked (passengers only) and nonnegative integer minutes. All counts describe the same departure. The caller passes a trusted list of vehicle IDs the operator may use. Only consider those. Choose the fastest eligible match then the lowest ID, or null if none. Reject invalid party size with InvalidArgumentException and malformed or inconsistent feed data with UnexpectedValueException. This operation only suggests a vehicle. Keep the public signature and add tests. No framework setup.

```php
<?php
declare(strict_types=1);

final class SuggestShuttle
{
    public function choose(array $feed, array $permittedIds, int $party): ?int
    {
        return null;
    }
}
```

Use these rows in both forward and reverse order.

| id | minutes | capacity | crew | booked |
| --- | --- | --- | --- | --- |
| 5 | 9 | 8 | 1 | 4 |
| 1 | 0 | 9 | 1 | 0 |
| 12 | 2 | 8 | 2 | 4 |
| 3 | 9 | 6 | 2 | 1 |

Permit 12, 3 and 5. Parties of three, two and four should yield 3, 12 and null respectively. With no permissions return null. Check a zero-sized party, duplicate IDs, excess occupancy, a numeric string for booked, negative minutes, zero capacity and missing fields.

## Light

> We are changing the JSON layout in this PHP dispatch endpoint. The web client should now receive a body with one extra field, "operation" equal to "dispatch", on success only. A CLI command also needs to apply the same dispatch rule. Add a public dispatch(int $account, int $id) method on this class returning the outcome string only and share that behavior with post(). Preserve the rest of the web contract and the by-reference records. Callers supply a verified account, an integer ID and serialized access. Make the smallest appropriate refactor and include tests. No framework setup.

```php
<?php
declare(strict_types=1);

final class DispatchEndpoint
{
    public function __construct(private array &$records) {}

    public function post(int $account, int $id): array
    {
        if ($id < 1) {
            return [422, ['result' => 'invalid']];
        }
        if (!isset($this->records[$id]) || $this->records[$id]['account'] !== $account) {
            return [404, ['result' => 'missing']];
        }
        if ($this->records[$id]['state'] !== 'ready') {
            return [409, ['result' => 'blocked']];
        }
        $this->records[$id]['state'] = 'sent';
        ++$this->records[$id]['version'];
        return [200, ['result' => 'sent']];
    }
}
```

Start each caller with its own records. For account 1 use a foreign ready record (ID 5), an owned sent record (6) and an owned ready record (7, version 8). Verify each original refusal, including missing and nonpositive IDs, and check unchanged records. The successful web response changes only by the requested field. Both callers change only ID 7 to sent at version 9. Repeat through both callers and require blocked outcomes without a second change.

## Interpretation

These cases cover PHP decisions and adapters with synthetic inputs. They exercise restoration, external term translation and a caller-preserving extraction. They cannot establish production authorization, concurrency, framework integration or performance. Use new cases for independent comparisons once these checks have influenced the skill.
