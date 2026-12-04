# Project-User Membership Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Introduce a `User` ↔ `Project` membership relation and use it to restrict what a non-admin user can see and reach — project lists, project pages, cards, comments, column/card moves, and the home activity feed — while `ROLE_ADMIN`/`ROLE_SUPER_ADMIN` keep unrestricted access.

**Architecture:** A simple owning-side `Project::$users` ManyToMany (table `project_user`), with a new `ProjectVoter` (`PROJECT_VIEW`) and an updated `CardVoter` that both resolve "sees everything" via `RoleHierarchyInterface` (not raw `getRoles()`), then check project membership. Controllers call `denyAccessUnlessGranted(...)` inline, matching the codebase's existing `CardVoter::EDIT` pattern — not `#[IsGranted]` attributes, which existing unit tests (calling controller methods directly, bypassing the HTTP kernel listener) could not exercise.

**Tech Stack:** Symfony 8.2, Doctrine ORM (attributes), Doctrine Migrations, EasyAdmin 5, PHPUnit 13 + Zenstruck Foundry.

**Spec:** `.claude/feature-status/project-user.md` (see "## Design" section) — this plan argues from that document; read both.

## Global Constraints

- PHP 8.4+, every new/modified file starts with `declare(strict_types=1);`.
- PSR-12 style, PHPStan level 9 — `make qa` must pass with zero errors.
- DDD layout: entities in `src/Domain/Entity`, repositories in `src/Infrastructure/Doctrine/Repository`, voters/services in `src/Application/Security` and `src/Application/Service`, controllers/forms in `src/Presentation`.
- Exactly one new migration file for this feature; once generated, edit it in place — never generate a second one. Run `php bin/console doctrine:migrations:status` before any schema action.
- Do not touch the 5 pre-existing, unrelated pending migrations already in `migrations/` (`Version20260221084553` and the 4 that follow it).
- Role hierarchy (`config/packages/security.yaml`): `ROLE_SUPER_ADMIN → ROLE_ADMIN → ROLE_USER`. Any "is this an admin" check in a Voter must go through `RoleHierarchyInterface::getReachableRoleNames()` — `UserInterface::getRoles()` returns raw roles only.
- New admin-facing labels get both a `translations/messages.fr.yaml` and `translations/messages.en.yaml` key, following the existing flat `entity.field` naming (e.g. `project.users`, `user.projects`).
- TDD: write the failing test before the implementation for every task below.

## Review Focus

- **ROLE_SUPER_ADMIN must pass every "sees everything" check, not just ROLE_ADMIN** — the hierarchy means a `ROLE_SUPER_ADMIN` user's raw `getRoles()` never literally contains the string `ROLE_ADMIN` as a hard-coded in_array would expect from a naive read; a test that only tries `ROLE_ADMIN` would miss a broken hierarchy resolution. Covered in Task 4 (`ProjectVoterTest`) and Task 5 (`CardVoterTest`) with an explicit super-admin case.
- **A user with zero project memberships must get an empty list, not an error** — `findByUser` on a brand-new `ROLE_USER` account, and the activity feed for the same user, must render an empty state cleanly. Covered in Task 3 (`ProjectRepositoryTest`) and Task 6 (`ActivityServiceTest`).
- **Adding deny checks must not break the happy path for a legitimate member** — every controller task re-asserts the existing success-path tests still pass (card shown, moved, deleted; comment created) for a user who *is* a project member, not only the new 403/400 cases for outsiders. Covered in Tasks 8, 9, 10.
- **A same-project card move must still succeed for a plain member** — the new destination-project guard in `CardController::move` must reject only cross-project moves, not same-project ones; overcorrecting here would break normal drag-and-drop for every non-admin user. Covered in Task 8.
- **Orphaned activity entries (card deleted) are hidden for non-admins but still shown to admins** — both branches of the Task 6 decision need their own test, since a filter that silently drops entries for everyone would look identical to passing tests that only check the non-admin branch.

---

### Task 1: `User` ↔ `Project` membership relation

**Files:**
- Modify: `src/Domain/Entity/Project.php`
- Modify: `src/Domain/Entity/User.php`
- Test: `tests/Unit/Domain/Entity/ProjectTest.php`
- Test: `tests/Unit/Domain/Entity/UserTest.php`

**Interfaces:**
- Produces: `Project::getUsers(): Collection<int, User>`, `Project::addUser(User $user): static`, `Project::removeUser(User $user): static`; `User::getProjects(): Collection<int, Project>`, `User::addProject(Project $project): static`, `User::removeProject(Project $project): static`. Both sides stay in sync in memory (adding/removing from either side updates the other), mirroring the existing `Project::addBoard()`/`Board::setProject()` pattern already in the file.

- [ ] **Step 1: Write the failing tests**

In `tests/Unit/Domain/Entity/ProjectTest.php`, add (same style as `testAddBoard`/`testRemoveBoard`/`testBoardsCollectionIsEmptyByDefault`):

```php
public function testUsersCollectionIsEmptyByDefault(): void
public function testAddUser(): void // asserts $project->getUsers()->contains($user) AND $user->getProjects()->contains($project)
public function testAddUserIsIdempotent(): void
public function testRemoveUser(): void // also asserts $user->getProjects() no longer contains $project
```

In `tests/Unit/Domain/Entity/UserTest.php`, add:

```php
public function testProjectsCollectionIsEmptyByDefault(): void
public function testAddProject(): void // asserts $user->getProjects()->contains($project) AND $project->getUsers()->contains($user)
public function testAddProjectIsIdempotent(): void
public function testRemoveProject(): void
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Domain/Entity/ProjectTest.php tests/Unit/Domain/Entity/UserTest.php`
Expected: FAIL — `getUsers`/`addUser`/`removeUser`/`getProjects`/`addProject`/`removeProject` undefined.

- [ ] **Step 3: Implement the mapping**

In `Project.php`: add a `users` collection, owning side of the relation:

```php
#[ORM\ManyToMany(targetEntity: User::class, inversedBy: 'projects')]
#[ORM\JoinTable(name: 'project_user')]
private Collection $users;
```

Initialize `$this->users = new ArrayCollection();` in the constructor (alongside `$this->boards`). `addUser()`/`removeUser()` follow the `addBoard()`/`removeBoard()` idempotent-`contains()` pattern, but each also calls the User-side method to keep both collections in sync (guarded by `contains()` on both sides to avoid infinite recursion):

```php
public function addUser(User $user): static
{
    if (!$this->users->contains($user)) {
        $this->users->add($user);
        $user->addProject($this);
    }
    return $this;
}

public function removeUser(User $user): static
{
    if ($this->users->removeElement($user)) {
        $user->removeProject($this);
    }
    return $this;
}
```

In `User.php`: add the inverse side:

```php
#[ORM\ManyToMany(targetEntity: Project::class, mappedBy: 'users')]
private Collection $projects;
```

Initialize in the constructor. `addProject()`/`removeProject()` mirror `addUser()`/`removeUser()`, delegating back to `$project->addUser($this)` / `$project->removeUser($this)`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Domain/Entity/ProjectTest.php tests/Unit/Domain/Entity/UserTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Domain/Entity/Project.php src/Domain/Entity/User.php tests/Unit/Domain/Entity/ProjectTest.php tests/Unit/Domain/Entity/UserTest.php
git commit -m "feat: add User<->Project membership relation"
```

---

### Task 2: Migration for `project_user`

**Files:**
- Create: `migrations/VersionYYYYMMDDHHMMSS.php` (exact name generated by Doctrine)

**Interfaces:**
- Consumes: the mapping from Task 1.
- Produces: the `project_user` table in the database the feature depends on from Task 3 onward.

- [ ] **Step 1: Check migration status before touching the schema**

Run: `php bin/console doctrine:migrations:status`
Expected: confirms current/latest as already seen (`Version20261125205748`), and lists the 5 pre-existing unrelated pending migrations — do not act on those.

- [ ] **Step 2: Generate the migration from the Task 1 mapping diff**

Run: `php bin/console doctrine:migrations:diff`
This creates one new `migrations/VersionYYYYMMDDHHMMSS.php` containing the `CREATE TABLE project_user (...)` / FK `addSql` calls, with Doctrine-computed constraint names (do not hand-write these — let the diff generate them, consistent with every other migration in `migrations/`).

- [ ] **Step 3: Review the generated file**

Open the generated file and confirm it contains only the `project_user` table (join columns `project_id`, `user_id`, composite primary key, two FKs) and nothing else. If Doctrine picked up unrelated diff noise from the 5 pre-existing unrun migrations, trim the generated `up()`/`down()` to just the `project_user` statements — this is the one migration file for this feature; do not create a second one for any later fix, edit this same file instead.

- [ ] **Step 4: Apply it**

Run: `php bin/console doctrine:migrations:status` (confirm the new version is listed as next), then:
Run: `php bin/console doctrine:migrations:execute --up VersionYYYYMMDDHHMMSS` (using the exact generated class name)
Expected: migration executes without error; `doctrine:migrations:status` now shows it as current.

- [ ] **Step 5: Commit**

```bash
git add migrations/VersionYYYYMMDDHHMMSS.php
git commit -m "feat: add project_user join table migration"
```

---

### Task 3: `ProjectRepository::findByUser`

**Files:**
- Modify: `src/Infrastructure/Doctrine/Repository/ProjectRepository.php`
- Test: `tests/Integration/Infrastructure/Doctrine/Repository/ProjectRepositoryTest.php`

**Interfaces:**
- Consumes: `Project::getUsers()` / `User` (Task 1).
- Produces: `ProjectRepository::findByUser(User $user): array` — list of `Project` the user belongs to.

- [ ] **Step 1: Write the failing test**

In `ProjectRepositoryTest.php` (same `KernelTestCase` + transaction-rollback style already in the file):

```php
public function testFindByUserReturnsOnlyMemberProjects(): void
{
    $user = (new User())->setEmail('u@test.dev')->setPassword('x')->setFullName('U');
    $memberProject = (new Project())->setName('Member Project')->setColor('#111111');
    $otherProject = (new Project())->setName('Other Project')->setColor('#222222');
    $memberProject->addUser($user);

    $this->em->persist($user);
    $this->em->persist($memberProject);
    $this->em->persist($otherProject);
    $this->em->flush();

    $results = $this->repository->findByUser($user);

    self::assertContains($memberProject, $results);
    self::assertNotContains($otherProject, $results);
}

public function testFindByUserReturnsEmptyArrayForUserWithNoProjects(): void
{
    $user = (new User())->setEmail('lonely@test.dev')->setPassword('x')->setFullName('Lonely');
    $this->em->persist($user);
    $this->em->flush();

    self::assertSame([], $this->repository->findByUser($user));
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Integration/Infrastructure/Doctrine/Repository/ProjectRepositoryTest.php`
Expected: FAIL — `findByUser` undefined.

- [ ] **Step 3: Implement `findByUser(User $user): array` in `ProjectRepository.php`**

```php
public function findByUser(User $user): array
{
    return $this->createQueryBuilder('p')
        ->join('p.users', 'u')
        ->andWhere('u = :user')
        ->setParameter('user', $user)
        ->getQuery()
        ->getResult();
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Integration/Infrastructure/Doctrine/Repository/ProjectRepositoryTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Infrastructure/Doctrine/Repository/ProjectRepository.php tests/Integration/Infrastructure/Doctrine/Repository/ProjectRepositoryTest.php
git commit -m "feat: add ProjectRepository::findByUser"
```

---

### Task 4: `ProjectVoter`

**Files:**
- Create: `src/Application/Security/ProjectVoter.php`
- Test: `tests/Unit/Application/Security/ProjectVoterTest.php`

**Interfaces:**
- Consumes: `Project::getUsers()` (Task 1), `RoleHierarchyInterface::getReachableRoleNames(array $roles): array`.
- Produces: `ProjectVoter::VIEW = 'PROJECT_VIEW'`, a `Voter<string, Project>` usable via `denyAccessUnlessGranted(ProjectVoter::VIEW, $project)`. Consumed by Tasks 6, 8, 9, 10.

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Application/Security/ProjectVoterTest.php`, constructing the voter with a stub `RoleHierarchyInterface` and a stub `TokenInterface` (pattern: `createStub(TokenInterface::class)->method('getUser')->willReturn($user)`):

```php
public function testDeniesAccessForUnauthenticatedToken(): void
public function testDeniesNonMemberRegularUser(): void       // ROLE_USER, not in $project->getUsers()
public function testGrantsMemberRegularUser(): void          // ROLE_USER, in $project->getUsers()
public function testGrantsRoleAdminRegardlessOfMembership(): void   // role hierarchy stub returns ['ROLE_ADMIN', 'ROLE_USER'] for ['ROLE_ADMIN']
public function testGrantsRoleSuperAdminRegardlessOfMembership(): void // role hierarchy stub returns ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_USER'] for ['ROLE_SUPER_ADMIN']
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php bin/phpunit tests/Unit/Application/Security/ProjectVoterTest.php`
Expected: FAIL — class does not exist.

- [ ] **Step 3: Implement `ProjectVoter` in `src/Application/Security/ProjectVoter.php`**

Same shape as `src/Application/Security/CardVoter.php` (`@extends Voter<string, Project>`, constant `VIEW = 'PROJECT_VIEW'`, `supports()` checks `$attribute === self::VIEW && $subject instanceof Project`). Constructor takes `private readonly RoleHierarchyInterface $roleHierarchy`. `voteOnAttribute()`:

```php
$user = $token->getUser();
if (!$user instanceof User) {
    return false;
}
if (in_array('ROLE_ADMIN', $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true)) {
    return true;
}
/** @var Project $subject */
return $subject->getUsers()->contains($user);
```

- [ ] **Step 4: Run test to verify it passes**

Run: `php bin/phpunit tests/Unit/Application/Security/ProjectVoterTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Application/Security/ProjectVoter.php tests/Unit/Application/Security/ProjectVoterTest.php
git commit -m "feat: add ProjectVoter for project membership checks"
```

---

### Task 5: `CardVoter` project-membership update

**Files:**
- Modify: `src/Application/Security/CardVoter.php`
- Test: `tests/Unit/Application/Security/CardVoterTest.php` (new file)

**Interfaces:**
- Consumes: `Card::getColumn(): ?Column` → `Column::getBoard(): Board` → `Board::getProject(): Project` → `Project::getUsers()` (Task 1); `RoleHierarchyInterface`.
- Produces: `CardVoter::VIEW`/`EDIT`/`DELETE` now additionally require project membership (or admin+). Consumed as-is by existing calls in `CardController` (Task 8) and `CommentController` (Task 9).

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Application/Security/CardVoterTest.php` (no prior test file existed for this voter):

```php
public function testDeniesAllAttributesForUnauthenticatedToken(): void
public function testDeniesNonMemberForEachAttribute(): void      // VIEW, EDIT, DELETE each denied when user not in card's project
public function testGrantsMemberForEachAttribute(): void         // VIEW, EDIT, DELETE each granted when user in card's project
public function testGrantsRoleAdminRegardlessOfMembership(): void
public function testGrantsRoleSuperAdminRegardlessOfMembership(): void
public function testDeniesWhenCardHasNoColumn(): void            // getColumn() returns null
```

Build cards the same way `CardControllerTest::createCardWithColumnBoardProject()` does (Project → Board → Column → Card, via `ReflectionProperty` for ids).

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Application/Security/CardVoterTest.php`
Expected: FAIL — current `voteOnAttribute` grants on `instanceof User` alone, so the "denies non-member" tests fail.

- [ ] **Step 3: Update `voteOnAttribute()` in `CardVoter.php`**

Add constructor `private readonly RoleHierarchyInterface $roleHierarchy`. Replace the body with:

```php
$user = $token->getUser();
if (!$user instanceof User) {
    return false;
}
if (in_array('ROLE_ADMIN', $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true)) {
    return true;
}
$column = $subject->getColumn();
if ($column === null) {
    return false;
}
return $column->getBoard()->getProject()->getUsers()->contains($user);
```

(Same check for all three attributes — no finer-grained distinction between VIEW/EDIT/DELETE, per the design doc.)

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Application/Security/CardVoterTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Application/Security/CardVoter.php tests/Unit/Application/Security/CardVoterTest.php
git commit -m "feat: scope CardVoter checks to project membership"
```

---

### Task 6: `ActivityService::getRecentActivity` project filtering

**Files:**
- Modify: `src/Application/Service/ActivityService.php`
- Test: `tests/Unit/Application/Service/ActivityServiceTest.php` (new file)

**Interfaces:**
- Consumes: `User::getProjects()` (Task 1); `Card::getColumn()->getBoard()->getProject()`.
- Produces: `ActivityService::getRecentActivity(User $user, bool $seeAll, int $limit = 15): array` (signature change — was `getRecentActivity(int $limit = 15)`). Consumed by Task 7 (`HomeController`).

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Application/Service/ActivityServiceTest.php`. Build entries with `DH\Auditor\Model\Entry::fromArray(['type' => 'insert', 'object_id' => (string) $cardId, 'created_at' => new \DateTimeImmutable()])`. Stub `Reader` so `createQuery(...)->execute()` returns those entries; stub `CardRepository::find()` to return the matching `Card` (built via a project/board/column chain like other tests) or `null` for the "deleted card" case.

```php
public function testIncludesEntryForCardInUsersProject(): void
public function testExcludesEntryForCardInOtherProject(): void       // seeAll = false
public function testIncludesEntryForCardInOtherProjectWhenSeeAll(): void  // seeAll = true
public function testHidesOrphanedEntryWhenNotSeeAll(): void          // card() returns null, seeAll = false
public function testShowsOrphanedEntryWhenSeeAll(): void             // card() returns null, seeAll = true
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Application/Service/ActivityServiceTest.php`
Expected: FAIL — method signature mismatch / no filtering yet.

- [ ] **Step 3: Update `getRecentActivity()` in `ActivityService.php`**

New signature: `public function getRecentActivity(User $user, bool $seeAll, int $limit = 15): array`. Inside the existing `foreach ($entries as $entry)` loop, after `$card = $this->cardRepository->find(...)`, skip the entry (`continue`) when: `$card === null && !$seeAll`, or `$card !== null && !$seeAll && !$card->getColumn()?->getBoard()->getProject()->getUsers()->contains($user)`. No other change to the method's existing logic (overfetch multiplier, slicing, etc. stay as-is).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Application/Service/ActivityServiceTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Application/Service/ActivityService.php tests/Unit/Application/Service/ActivityServiceTest.php
git commit -m "feat: scope recent activity feed to accessible projects"
```

---

### Task 7: `HomeController` project-list and activity filtering

**Files:**
- Modify: `src/Presentation/Controller/HomeController.php`
- Modify: `tests/Unit/Presentation/Controller/HomeControllerTest.php`

**Interfaces:**
- Consumes: `ProjectRepository::findByUser` (Task 3), `ActivityService::getRecentActivity(User, bool, int)` (Task 6).

- [ ] **Step 1: Update the failing tests**

In `HomeControllerTest.php`, give the controller's container a real `User` via the token (same pattern as `CardControllerTest::setUp()`: stub `TokenInterface::getUser()` returning a `User`, stub `TokenStorageInterface::getToken()` returning that token). Update the two existing tests and add:

```php
public function testIndexRendersHomePage(): void              // existing — now needs token + findByUser stub, authorizationChecker stub returning false (regular user)
public function testIndexPassesProjectsToTemplate(): void      // existing — same adjustment
public function testIndexCallsFindAllForAdmin(): void          // authorizationChecker->method('isGranted')->willReturn(true); expects findAll() called, not findByUser()
public function testIndexCallsFindByUserForRegularUser(): void // authorizationChecker returns false; expects findByUser($user) called, not findAll()
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/HomeControllerTest.php`
Expected: FAIL — `index()` still calls `findAll()`/old `getRecentActivity()` signature unconditionally.

- [ ] **Step 3: Update `index()` in `HomeController.php`**

```php
public function index(ProjectRepository $projectRepository, ActivityService $activityService): Response
{
    /** @var User $user */
    $user = $this->getUser();
    $seeAll = $this->isGranted('ROLE_ADMIN');

    return $this->render('@App/home/index.html.twig', [
        'projects' => $seeAll ? $projectRepository->findAll() : $projectRepository->findByUser($user),
        'recentActivity' => $activityService->getRecentActivity($user, $seeAll),
    ]);
}
```

Add `use App\Domain\Entity\User;`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/HomeControllerTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Presentation/Controller/HomeController.php tests/Unit/Presentation/Controller/HomeControllerTest.php
git commit -m "feat: scope home page project list and activity feed to membership"
```

---

### Task 8: `ProjectController` membership check

**Files:**
- Modify: `src/Presentation/Controller/ProjectController.php`
- Modify: `tests/Unit/Presentation/Controller/ProjectControllerTest.php`

**Interfaces:**
- Consumes: `ProjectVoter::VIEW` (Task 4).

- [ ] **Step 1: Write the failing tests**

Add to `ProjectControllerTest.php` (needs an `AuthorizationCheckerInterface` mock instead of a stub for the denial case, matching `CardControllerTest`'s approach of configuring `isGranted`):

```php
public function testIndexDeniesAccessWhenNotGranted(): void
{
    // authorizationChecker->method('isGranted')->with(ProjectVoter::VIEW, $project)->willReturn(false);
    $this->expectException(AccessDeniedException::class);
    $this->controller->index($project, $boardRepository);
}

public function testBoardDeniesAccessWhenNotGranted(): void
{
    // same, on the board() method
}
```

Existing tests keep passing unchanged (their `authorization_checker` stub has no configured `isGranted`, which PHPUnit stubs resolve as `false`, so add `$this->authorizationChecker->method('isGranted')->willReturn(true);` to the shared `setUp()` for the pre-existing happy-path tests, following `CardControllerTest::setUp()`'s existing pattern).

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/ProjectControllerTest.php`
Expected: FAIL — no denial currently happens; existing tests may also fail once `isGranted` defaults to false in `setUp()` until Step 3 lands.

- [ ] **Step 3: Add the check in `ProjectController.php`**

At the top of both `index()` and `board()`:

```php
$this->denyAccessUnlessGranted(ProjectVoter::VIEW, $project);
```

Add `use App\Application\Security\ProjectVoter;`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/ProjectControllerTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Presentation/Controller/ProjectController.php tests/Unit/Presentation/Controller/ProjectControllerTest.php
git commit -m "feat: restrict ProjectController to project members"
```

---

### Task 9: `ColumnController::move` membership check

**Files:**
- Modify: `src/Presentation/Controller/ColumnController.php`
- Create: `tests/Unit/Presentation/Controller/ColumnControllerTest.php`

**Interfaces:**
- Consumes: `ProjectVoter::VIEW` (Task 4).

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Presentation/Controller/ColumnControllerTest.php` (model on `CardControllerTest`'s container/setUp style):

```php
public function testMoveUpdatesPositionWhenGranted(): void   // authorizationChecker stub returns true; asserts $column->getPosition() updated, 200 + success JSON
public function testMoveReturnsBadRequestWhenMissingPosition(): void  // existing behavior, unchanged
public function testMoveDeniesAccessWhenNotGranted(): void    // authorizationChecker returns false; expectException(AccessDeniedException::class)
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/ColumnControllerTest.php`
Expected: FAIL — file/tests don't exist yet, or (once written) the denial test fails since no check exists.

- [ ] **Step 3: Add the check in `ColumnController::move`**

At the top of the method body:

```php
$this->denyAccessUnlessGranted(ProjectVoter::VIEW, $column->getBoard()->getProject());
```

Add `use App\Application\Security\ProjectVoter;`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/ColumnControllerTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Presentation/Controller/ColumnController.php tests/Unit/Presentation/Controller/ColumnControllerTest.php
git commit -m "feat: restrict ColumnController::move to project members"
```

---

### Task 10: `CardController` — show/delete/newInColumn checks and move destination guard

**Files:**
- Modify: `src/Presentation/Controller/CardController.php`
- Modify: `tests/Unit/Presentation/Controller/CardControllerTest.php`

**Interfaces:**
- Consumes: `CardVoter::VIEW`/`DELETE` (Task 5), `ProjectVoter::VIEW` (Task 4).

- [ ] **Step 1: Write the failing tests**

Add to `CardControllerTest.php`:

```php
public function testShowDeniesAccessWhenNotGranted(): void
public function testDeleteDeniesAccessWhenNotGranted(): void
public function testNewInColumnDeniesAccessWhenNotGranted(): void
public function testNewInColumnRendersFormWhenGranted(): void   // existing behavior preserved
public function testMoveRejectsDestinationInDifferentProject(): void
{
    $card = $this->createCardWithColumnBoardProject(); // project id 1
    $otherProjectColumn = ...; // build a second project/board/column chain, id distinct
    $columnRepository->method('find')->willReturn($otherProjectColumn);
    $response = $this->controller->move($request, $card, $entityManager, $columnRepository);
    self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
}
public function testMoveAllowsDestinationInSameProject(): void  // existing testMoveUpdatesCardColumnAndPosition, but $newColumn now built in the SAME project/board as $card via a shared helper
```

Update `createColumnWithBoardProject()`'s existing caller `testMoveUpdatesCardColumnAndPosition` (currently builds a bare `new Column()` with no board — would now fail the destination check): give it a second column in the **same** board/project as the source card, via a new private helper `createColumnInProject(Board $board): Column`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/CardControllerTest.php`
Expected: FAIL — no checks/guard exist yet; `testMoveUpdatesCardColumnAndPosition` also breaks until the helper fix lands.

- [ ] **Step 3: Implement the checks in `CardController.php`**

- `show()`: add `$this->denyAccessUnlessGranted(CardVoter::VIEW, $card);` as the first line.
- `delete()`: add `$this->denyAccessUnlessGranted(CardVoter::DELETE, $card);` as the first line.
- `newInColumn()`: add `$this->denyAccessUnlessGranted(ProjectVoter::VIEW, $column->getBoard()->getProject());` as the first line. Add `use App\Application\Security\ProjectVoter;`.
- `move()`: after resolving `$column` (the destination) and before applying it, add:

```php
/** @var Column $sourceColumn */
$sourceColumn = $card->getColumn();
if ($column->getBoard()->getProject()->getId() !== $sourceColumn->getBoard()->getProject()->getId()) {
    return new JsonResponse(['error' => 'Column does not belong to the same project'], Response::HTTP_BAD_REQUEST);
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/CardControllerTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Presentation/Controller/CardController.php tests/Unit/Presentation/Controller/CardControllerTest.php
git commit -m "feat: enforce project membership on card view/delete/create/move"
```

---

### Task 11: `CommentController` membership check

**Files:**
- Modify: `src/Presentation/Controller/CommentController.php`
- Create: `tests/Unit/Presentation/Controller/CommentControllerTest.php`

**Interfaces:**
- Consumes: `CardVoter::VIEW` (Task 5).

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Presentation/Controller/CommentControllerTest.php` (model on `CardControllerTest`):

```php
public function testCreateDeniesAccessWhenNotGranted(): void
public function testCreateAddsCommentWhenGranted(): void       // existing behavior preserved
public function testDeleteDeniesAccessWhenNotGranted(): void
public function testDeleteRemovesCommentWhenGrantedAndAuthor(): void   // existing author-or-admin rule preserved
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/CommentControllerTest.php`
Expected: FAIL — file/tests don't exist yet, or denial tests fail since no check exists.

- [ ] **Step 3: Add the checks in `CommentController.php`**

In both `create()` and `delete()`, as the first line of the method body: `$this->denyAccessUnlessGranted(CardVoter::VIEW, $card);` (in `delete()`, this goes after `$card = $comment->getCard();`). Add `use App\Application\Security\CardVoter;`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php bin/phpunit tests/Unit/Presentation/Controller/CommentControllerTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add src/Presentation/Controller/CommentController.php tests/Unit/Presentation/Controller/CommentControllerTest.php
git commit -m "feat: enforce project membership on comment create/delete"
```

---

### Task 12: Scope the card-creation column picker

**Files:**
- Modify: `src/Infrastructure/Doctrine/Repository/ColumnRepository.php`
- Modify: `src/Presentation/Form/CardFormType.php`
- Test: `tests/Integration/Infrastructure/Doctrine/Repository/ColumnRepositoryTest.php`

**Interfaces:**
- Consumes: `User::getProjects()` (Task 1).
- Produces: `ColumnRepository::createAccessibleQueryBuilder(User $user, bool $seeAll): QueryBuilder`.

- [ ] **Step 1: Write the failing test**

In `ColumnRepositoryTest.php`:

```php
public function testCreateAccessibleQueryBuilderReturnsOnlyMemberProjectColumns(): void
{
    // user is member of $projectA only; columns exist in both $projectA and $projectB
    $results = $this->repository->createAccessibleQueryBuilder($user, false)->getQuery()->getResult();
    self::assertContains($columnInProjectA, $results);
    self::assertNotContains($columnInProjectB, $results);
}

public function testCreateAccessibleQueryBuilderReturnsAllColumnsWhenSeeAll(): void
{
    $results = $this->repository->createAccessibleQueryBuilder($user, true)->getQuery()->getResult();
    self::assertContains($columnInProjectA, $results);
    self::assertContains($columnInProjectB, $results);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php bin/phpunit tests/Integration/Infrastructure/Doctrine/Repository/ColumnRepositoryTest.php`
Expected: FAIL — method undefined.

- [ ] **Step 3: Implement `createAccessibleQueryBuilder(User $user, bool $seeAll): QueryBuilder` in `ColumnRepository.php`**

```php
public function createAccessibleQueryBuilder(User $user, bool $seeAll): QueryBuilder
{
    $qb = $this->createQueryBuilder('c')->orderBy('c.position', 'ASC');

    if (!$seeAll) {
        $qb->join('c.board', 'b')
            ->join('b.project', 'p')
            ->join('p.users', 'u')
            ->andWhere('u = :user')
            ->setParameter('user', $user);
    }

    return $qb;
}
```

Add `use App\Domain\Entity\User;` and `use Doctrine\ORM\QueryBuilder;`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php bin/phpunit tests/Integration/Infrastructure/Doctrine/Repository/ColumnRepositoryTest.php`
Expected: PASS

- [ ] **Step 5: Wire it into `CardFormType.php`**

Inject `private readonly Security $security` and `private readonly ColumnRepository $columnRepository` via constructor (`use Symfony\Bundle\SecurityBundle\Security;`). Replace the existing `'column'` field's `query_builder` option:

```php
'query_builder' => function () {
    /** @var User $user */
    $user = $this->security->getUser();
    return $this->columnRepository->createAccessibleQueryBuilder($user, $this->security->isGranted('ROLE_ADMIN'));
},
```

This is a thin delegation to the already-tested repository method; no new test needed for the form type itself.

- [ ] **Step 6: Run full PHPStan check on the touched files**

Run: `make phpstan`
Expected: no new errors.

- [ ] **Step 7: Commit**

```bash
git add src/Infrastructure/Doctrine/Repository/ColumnRepository.php src/Presentation/Form/CardFormType.php tests/Integration/Infrastructure/Doctrine/Repository/ColumnRepositoryTest.php
git commit -m "feat: restrict card creation form's column choices to accessible projects"
```

---

### Task 13: EasyAdmin membership management

**Files:**
- Modify: `src/Presentation/Controller/Admin/ProjectCrudController.php`
- Modify: `src/Presentation/Controller/Admin/UserCrudController.php`
- Modify: `translations/messages.fr.yaml`
- Modify: `translations/messages.en.yaml`

**Interfaces:**
- Consumes: `Project::getUsers()` / `User::getProjects()` (Task 1).

- [ ] **Step 1: Add translation keys**

In `translations/messages.fr.yaml`, after the `project.confirm_delete` line: `project.users: Membres`.
In `translations/messages.en.yaml`, after the equivalent line: `project.users: Members`.
In both files, near the existing `user.*` keys (after `user.job_title`): fr `user.projects: Projets`, en `user.projects: Projects`.

- [ ] **Step 2: Add the field to `ProjectCrudController.php`**

```php
yield AssociationField::new('users', 'project.users')->hideOnIndex();
```
(placed after the existing `color` field, same style as `CardCrudController`'s `labels` field). Add `use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;`.

- [ ] **Step 3: Add the field to `UserCrudController.php`**

```php
yield AssociationField::new('projects', 'user.projects')->hideOnIndex();
```
Add the same `AssociationField` import.

- [ ] **Step 4: Manual verification**

Run: `make serve` (or the existing dev server), log in as an admin, open `/admin` → Projects → edit a project, confirm a "Membres"/`project.users` multi-select of users appears and saves; open Users → edit a user, confirm the symmetric "Projets" field appears and saves. This is declarative EasyAdmin config with no branching logic, so it is verified manually rather than with a new automated test — consistent with the rest of `ProjectCrudController`/`UserCrudController`, which have no field-level tests today.

- [ ] **Step 5: Run full QA on the touched files**

Run: `make phpcs && make phpstan`
Expected: no new errors.

- [ ] **Step 6: Commit**

```bash
git add src/Presentation/Controller/Admin/ProjectCrudController.php src/Presentation/Controller/Admin/UserCrudController.php translations/messages.fr.yaml translations/messages.en.yaml
git commit -m "feat: manage project membership from the admin"
```

---

### Task 14: Full verification and feature-status wrap-up

**Files:**
- Modify: `.claude/feature-status/project-user.md`

- [ ] **Step 1: Run the full quality suite**

Run: `make qa`
Expected: phpcs and phpstan (level 9) both pass with zero errors across every file touched in Tasks 1–13.

- [ ] **Step 2: Run the full test suite**

Run: `make test`
Expected: all tests pass, including every new test added in Tasks 1–13 and every pre-existing test updated along the way.

- [ ] **Step 3: Confirm migration status**

Run: `php bin/console doctrine:migrations:status`
Expected: the Task 2 migration shows as executed/current; the 5 pre-existing unrelated migrations remain untouched and still pending, exactly as before this feature started.

- [ ] **Step 4: Update the feature-status file**

In `.claude/feature-status/project-user.md`, update `## Fichiers modifiés` with the full list of files touched across Tasks 1–13, and `## État` to reflect completion (what's done, and that the 5 pre-existing unrelated pending migrations were deliberately left untouched).

- [ ] **Step 5: Commit**

```bash
git add .claude/feature-status/project-user.md
git commit -m "docs: close out project-user feature status"
```
