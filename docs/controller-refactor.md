# Extract a label edit without exposing products

A Laravel controller edits a product label. A second caller needs the same operation. The team wants to share the edit while keeping the route's existing behavior. The [legacy review case](../tests/evaluations/cases.json) gives us a small contract to preserve.

| Request | Existing response | Stored effect |
| --- | --- | --- |
| Invalid label | 422 | None |
| Missing or inaccessible product | Same 404 response for both | None |
| Authorized edit with a stale version | 409 | None |
| Authorized edit with the current version | 204 with no body | Save the label and increment the version once |

**Counterexample.** The new action distinguishes `Missing` and `Denied`. A controller maps them to 404 and 403 respectively. A caller can now discover which product IDs exist in another account. Keep both internal outcomes and preserve the original public response.

## 1. Capture the route before moving code

Run the existing endpoint against synthetic fixtures. Record the status, body, relevant headers, stored label and version, and any observer or queue effects. Compare a missing ID with an inaccessible one, including an inaccessible record with a stale version. Check access before revealing whether the version matches.

## 2. Move one operation behind the same route

Leave request validation and the response in the web adapter. Pass the verified account, requested ID and validated values to the edit operation. Keep the existing scoped lookup, current authorization and version check protected by the same transaction. An inaccessible record filtered out by the lookup can simply produce `Missing`.

The following PHP CLI 8.2+ exercise uses the recorded status and state as expectations. Copy the whole block into a shell. The array represents serialized access to a small test store with globally unique product IDs. Account membership is the entire permission rule here. Each call receives a validated label.

```sh
php <<'PHP'
<?php
declare(strict_types=1);

enum Edit { case Missing; case Denied; case Stale; case Saved; }

function renameProduct(array &$rows, int $account, int $id, int $version, string $label): Edit
{
    $row = $rows[$id] ?? null;
    if ($row === null) {
        return Edit::Missing;
    }
    if ($row['account'] !== $account) {
        return Edit::Denied;
    }
    if ($row['version'] !== $version) {
        return Edit::Stale;
    }
    $rows[$id]['label'] = $label;
    ++$rows[$id]['version'];
    return Edit::Saved;
}

function statusFor(Edit $result): int
{
    return match ($result) {
        Edit::Missing, Edit::Denied => 404,
        Edit::Stale => 409,
        Edit::Saved => 204,
    };
}

$initial = [7 => ['account' => 1, 'version' => 3, 'label' => 'Lamp']];
$saved = [7 => ['account' => 1, 'version' => 4, 'label' => 'Desk lamp']];
foreach ([
    [1, 8, 3, 404],
    [2, 7, 2, 404],
    [1, 7, 2, 409],
    [1, 7, 3, 204],
] as [$account, $id, $version, $expected]) {
    $rows = $initial;
    $result = renameProduct($rows, $account, $id, $version, 'Desk lamp');
    if (statusFor($result) !== $expected || $rows !== ($expected === 204 ? $saved : $initial)) {
        throw new RuntimeException("Unexpected response or write for expected status $expected.");
    }
}
echo "All four edit cases passed.\n";
PHP
```

Change only the `Denied` mapping to 403 and rerun. The second case should fail even though it writes nothing. In Laravel the controller can use `response()->noContent()` for `Saved` and the existing error renderer for the remaining outcomes. Verify the 422 path in a route test because validation runs before this exercise starts.

## 3. Move the second caller and retest

| Level | Smallest useful change |
| --- | --- |
| [Strict](../skills/laravel-ddd-solid/references/strict.md) | Keep the outcome and use case free of HTTP and Eloquent types. Inject a scoped storage contract and implement it in a Laravel adapter. |
| [Balanced](../skills/laravel-ddd-solid/references/balanced.md) | Use one action for both callers. The action can own the Eloquent transaction. Each caller translates the outcome for its audience. |
| [Light](../skills/laravel-ddd-solid/references/light.md) | Share the edit in an existing model operation or a small action. Keep the HTTP mapping in the controller. |

Run the original route tests again. Submit the same successful edit with the old version and expect 409 without a second write. Check that the worker validates its own input, rechecks its authority and uses the same writer. Test concurrent updates against the application's database. The PHP exercise cannot establish database atomicity, response bodies, real authorization or observer behavior.

For rollout across deployments, see [legacy changes in small steps](../skills/laravel-ddd-solid/references/craftsmanship.md#legacy-changes-in-small-steps).
