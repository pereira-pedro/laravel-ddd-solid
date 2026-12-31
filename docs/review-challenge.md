# Both Laravel actions call `lockForUpdate()`. Which one can still cancel a dispatched order?

A buyer clicks **Cancel** while the warehouse dispatches the order. Only one operation may succeed. A successful cancellation must release the stock hold exactly once, even if the buyer retries.

The controller reads a `packed` order and passes a snapshot to the cancellation action. Inside a transaction, the action locks the current row, checks the buyer’s access again and handles any previous cancellation. Dispatch takes the same lock.

The versions differ in one line. If the check passes, each writes the cancellation and releases the hold together. Neither checks the state again.

```php
// A
$canCancel = $lockedState === OrderState::Packed;

// B
$canCancel = $snapshotState === OrderState::Packed;
```

**Which version would you block in review?** Describe the sequence of events that breaks the rule. What would your regression test assert?

<details>
<summary><strong>Reveal the race and the smallest fix</strong></summary>

**Block B.** The lock protects the row. It cannot update the copy the controller already read.

| Step | Cancellation | Dispatch |
| --- | --- | --- |
| 1 | Reads `packed` in the controller | |
| 2 | | Locks the row and writes `dispatched` |
| 3 | Waits for that row | Commits |
| 4 | Acquires the lock and reads `dispatched` | |

A refuses cancellation. B still sees `packed` in its snapshot, so it can overwrite dispatch and release the hold. Decide from the locked state.

To reproduce the race, use two connections to a disposable database. Confirm cancellation is waiting before you commit dispatch. Then assert that cancellation was refused, the order is still dispatched and the hold is unchanged. Separately, cancel a packed order twice with permission. Expect two successful responses and one release in total.

The [PostgreSQL test](../tests/laravel/postgres.php) checks the waiting cancellation against the working implementations. The faulty line above is a synthetic review exercise.

</details>

<details>
<summary><strong>Would you move the rule out of Eloquent?</strong></summary>

The [project setting](../README.md#set-the-project-policy) changes where the rule belongs. The regression test stays the same.

| Setting | Where the cancellation decision belongs |
| --- | --- |
| Light | A named method can decide from facts the model already loaded. A short action coordinates the writes. |
| Balanced | A Laravel action owns the transaction. A plain PHP rule decides whether the order can change state. |
| Strict | The domain owns the transition. A framework-independent use case coordinates it through a storage contract that a Laravel adapter implements. |

Light and Balanced can share [the same small action](../skills/laravel-ddd-solid/examples/cancellation/LaravelAction.php). Compare it with the [Strict use case](../skills/laravel-ddd-solid/examples/cancellation/Strict.php) or [follow one request](working-example.md#follow-one-request).

</details>

## Try your reviewer on both versions

You need Git, PHP CLI 8.2+ and Codex. The exercise works without a Laravel app or a database. Start in a scratch directory outside your projects. The skill-only ZIP omits the runner.

```sh
git clone --branch v0.1.0 --depth 1 https://github.com/pereira-pedro/laravel-ddd-solid.git
cd laravel-ddd-solid
```

Review the [runner](../tests/evaluations/runner.php) and [installer](../scripts/package.php) before running them. Each command prints a private temporary project path, first A and then B. Neither starts an agent.

Each project includes its own skill copy. **Already installed the skill for your Codex user?** Replace the final `skill` in both commands with `baseline` to omit the extra copy. A session using your user-level skill still counts as assisted.

```sh
php tests/evaluations/runner.php prepare cancellation a balanced skill
php tests/evaluations/runner.php prepare cancellation b balanced skill
```

Inspect the files. Open each printed directory separately in a fresh Codex session. Keep this page, the checkout and the other version outside that session. Give both sessions the same prompt.

> $laravel-ddd-solid Read request.md and perform the review it asks for. Keep files unchanged.

Check that both reviews used `balanced` from the project file. Did your reviewer catch the failure, leave the correct version alone and propose a test you would commit? Check that no files changed. Remove the two temporary projects when finished.

[Compare with an unassisted review](../tests/evaluations/README.md) or [install the skill](../README.md#install-locally). If the reviewer missed the race, raised a false alarm or added needless layers, [share a small synthetic example](https://github.com/pereira-pedro/laravel-ddd-solid/issues/new/choose). Keep private code and transcripts out of public issues. [Report security concerns privately](../SECURITY.md).
