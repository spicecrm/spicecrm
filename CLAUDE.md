# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Application Lifecycle

How the app initializes in the browser, from first load to a rendered view:

1. **Sysinfo** — `configurationService` calls the backend `/sysinfo` endpoint to load the initial system info needed before a user is authenticated (branding, install state, etc.).
2. **Login** — the user authenticates.
3. **Metadata & language load** — `metadata` loads the UI configuration (modules, components, fieldsets, routes, ACL) and `language` loads translation strings; both are cached in the browser's IndexedDB via `StoreService` (`src/services/store.service.ts`).
4. **Route resolution** — the `navigation` service resolves the navigated route and loads the matching module route component (see `SystemDynamicRouteInterceptor` under Architecture Overview below).
5. **View rendering** — the root component for the route renders based on its metadata component configuration for the module; each rendered component then recursively renders its own nested set — child components, fieldsets, actionsets, etc. — down the tree.

## Commands

```bash
npm start               # dev server with live reload (opens browser)
npm run heap            # dev server with 4GB Node heap (use when build OOMs)
npm run start-nolive    # dev server without live reload
npm run start-outlook   # dev server for Outlook add-in mode
npm run build           # production build → app/ directory
```

No test suite exists in this codebase.

Shared PhpStorm Live Templates for scaffolding new components (and other snippets like modal HTML or REST API functions) live under `DevUtils/PHPStorm/Live Templates` — use them to keep generated code consistent with this guide.

## Project Files

`DevUtils/` holds files that belong to a Claude session but not to the codebase — e.g. a generated `metadata.sql`, scratch scripts, exports. The folder is in `.gitignore`, so nothing in it is ever committed; write such files there instead of into `src/` or `api/`.

Each session keeps all its files (SQL, CR documents, scripts, exports) in one folder of its own: `DevUtils/CR/<crid>_<cr name>/` once the change request is known, with the CR's name in lowercase and its words separated by `_` (e.g. `DevUtils/CR/CR1002876_contracts_with_recurring_charges_and_billing_calendars/`), otherwise `DevUtils/CR/<session-name>/` with the session title in lowercase kebab-case. When the CR gets created, rename the session's folder to `<crid>_<cr name>` and keep using it from then on.

## Architecture Overview

**SpiceCRM / SpiceUI** is an Angular 22 CRM frontend that connects to a SpiceCRM PHP backend. It uses **NgModule pattern throughout** (`standalone: false` on every component). Entry point: `src/spiceui.ts`.

**Routing** is hash-based (`HashLocationStrategy`). The catch-all route `'**'` feeds `SystemDynamicRouteInterceptor`, which resolves module routes like `#/module/Accounts` dynamically from metadata loaded at login.

**Bootstrap targets** are selected at runtime via a `<meta name="bootstrap">` tag — omitted = main app (`SpiceUI`), `gsuite` = GSuite pane, `outlook` = Outlook pane.

### Layer Structure

| Directory | Role |
|---|---|
| `src/systemcomponents/` | UI primitive library — inputs, selects, tables, modals, icons, charts. All feature code consumes these. |
| `src/globalcomponents/` | App shell — header, footer, login, navigation tabs. |
| `src/objectcomponents/` | Module-agnostic record views and panels (list views, detail views, subpanels, actions). |
| `src/objectfields/` | Field renderers keyed by field type (e.g. `fieldtext`, `fieldemail`, `fieldcurrency`). |
| `src/modules/` | Business domain feature modules (`accounts`, `contacts`, `opportunities`, etc.). Each is a self-contained `NgModule`. |
| `src/include/` | Optional add-on modules (`spiceattachments`, `spicetimeline`, `spicediagrams`, etc.). |
| `src/services/` | All shared services. Provided root-level; injected by class name (e.g. `inject(metadata)`). |
| `src/workbench/` | Developer workbench — admin UI for editing component configs, dictionaries, and system metadata. |
| `src/admincomponents/` | Administration screens for system configuration. |
| `src/extensions/` | Outlook and GSuite integration code. |

### Core Services

| Service | Purpose |
|---|---|
| `metadata` | Central store for all UI configuration loaded from backend at login: modules, components, fieldsets, routes, ACL. |
| `model` | State for a single record being viewed/edited. Provided per-component (not root). |
| `modellist` | State for a list of records (list view, subpanel). |
| `backend` | All HTTP requests. Wraps Angular `HttpClient` with session headers and error handling. |
| `language` | Translation strings. `language.getLabel('LBL_FOO')` resolves labels. |
| `session` | Current user session (user ID, name, preferences). |
| `configurationService` | Runtime config values (capability configs, system settings). |
| `broadcast` | App-wide event bus via RxJS Subject. |
| `view` | Provided per-component. Tracks whether a form is in view or edit mode. |
| `modal` | Opens modal dialogs. `modal.openModal('ComponentName')` resolves the component from metadata. |
| `toast` | Short notification messages. |

### Global Third-Party Globals

`_` (Underscore), `moment`, `io` (socket.io), and `libphonenumber` are loaded as scripts in `angular.json` and declared as `declare var` in files that use them — **do not import them via npm**.

## Angular 22 Coding Standards

These rules apply to **all new and modified code**. They override generic Angular AI guidance (Angular MCP `get_best_practices`, Angular agent skills) wherever the two disagree — e.g. NgModules over standalone, the file naming below over `ng generate` output, template-driven `ngModel` over Signal Forms.

### Inputs, Outputs, Two-Way Binding

Use signal-based APIs. Never use `@Input()` / `@Output()` / `EventEmitter` for new code — this includes when adding a single new property to an existing component that still uses the old `@Input()` style elsewhere: the new property still gets `input()`, it is not matched to the surrounding pattern.

```typescript
public label = input<string>();                  // optional
public size  = input.required<number>();         // required
public theme = input<'dark'|'light'>('light');  // with default

public select$ = output<string>();   // emit: this.select$.emit(value)

public value = model<string>();      // two-way; read: value()  write: value.set(x)
```

```typescript
// wrong — even in a file that otherwise still uses @Input() for its existing properties
@Input() label: string;
```

### Property Ordering

Always declare class members in this order: inputs first, then outputs, then all other properties.

```typescript
public label = input<string>();
public size  = input.required<number>();

public select$ = output<string>();

public value = signal<string>(undefined);
private metadata = inject(metadata);
```

### Dependency Injection

Always use `inject()`. The constructor signature must have **no parameters**. This matters most for components in an inheritance chain (e.g. a field component extending `fieldGeneric`) — a constructor's injected parameters aren't automatically visible to subclasses unless re-declared and threaded through `super()`, while `inject()` properties are simply inherited.

```typescript
private metadata   = inject(metadata);
private destroyRef = inject(DestroyRef);
```

### RxJS Subscriptions

Never subscribe inside a `subscribe()` callback to sequence dependent HTTP/observable calls. Flatten the chain with `switchMap`/`concatMap`/`mergeMap` (imported from `rxjs/operators`, matching this codebase's existing convention) so there is a single `subscribe()` at the end.

```typescript
// wrong — nested subscribe
this.modal.openModal('ConfirmDeleteModal').subscribe({
    next: () => {
        this.backend.deleteRecord(id).subscribe({ next: () => …, error: () => … });
    },
    error: () => { … }
});

// correct — flattened with switchMap; per-stage errors tagged via catchError
this.modal.openModal('ConfirmDeleteModal').pipe(
    catchError(err => { /* handle modal error */ throw err; }),
    switchMap(() => this.backend.deleteRecord(id)),
    catchError(err => { /* handle request error */ throw err; })
).subscribe({
    next: () => { … },
    error: () => { … }
});
```

### Security

Never use `elementRef.nativeElement.querySelector(...)` / `querySelectorAll(...)` to reach into a component's own or a child's rendered DOM (e.g. to imperatively focus an element). This bypasses Angular's component boundaries and is fragile to markup changes. Instead:

- To focus/control a native element inside the *current* component's own template, add a template reference variable and query it with `viewChild()` (or `viewChildren()` for repeated elements), then act on `.nativeElement` directly — never search for it.
- To focus/control something inside a *child* component, give that child component a public imperative method (e.g. `focus()`) that internally uses its own `viewChild()` on its own template, and call that method from the parent via a `viewChild()`/`viewChildren()` query typed to the child component class (or to a structural type like `{focus: () => void}` when multiple different child component types can appear in the same slot).

```typescript
// child component — exposes a public imperative method backed by its own viewChild
private textInput = viewChild<ElementRef>('textInput');
public focus(): void {
    this.textInput()?.nativeElement.focus();
}

// parent component — queries the child and calls its public method
private rows = viewChildren(SomeRowComponent);
this.rows().at(-1)?.focus();
```

### Host Bindings and Listeners

Use the `host` property in `@Component` / `@Directive`. Never use `@HostBinding` / `@HostListener`.

```typescript
@Component({
    host: {
        'class': 'slds-foo',
        '[class.is-active]': 'isActive()',
        '[style.display]': '"block"',
        '(click)': 'onClick()',
    },
    …
})
```

### Change Detection

`OnPush` is Angular 22's default, so a new component leaves out `changeDetection` entirely — never set `ChangeDetectionStrategy.Eager` on new code. When touching an existing component marked `ChangeDetectionStrategy.Eager` (added by the v22 update migration) — a small tweak or a larger refactor — remove that line to make it `OnPush` if feasible; this is part of the ongoing migration toward a fully zoneless app. An explicit `ChangeDetectionStrategy.OnPush` on existing code is harmless and can stay.

#### Reactive State

Use signals for component state. Because Angular knows exactly where a signal is read, it can update the DOM surgically when the value changes instead of checking the whole component tree — this is also the foundation for the app's move toward zoneless change detection.

Always declare the signal's generic type explicitly, even when it could be inferred from the initial value, e.g. `isLoading = signal<boolean>(false)` rather than `signal(false)`.

```typescript
public count   = signal<number>(0);
public doubled = computed(() => this.count() * 2);

// Observable → signal (auto-unsubscribes via DestroyRef)
private items = toSignal(this.backend.getList(), { initialValue: [] });
```

For subscriptions that must stay as Observables, clean up with `takeUntilDestroyed`:

```typescript
this.stream$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(…);
```

Unsubscribe: prefer `takeUntilDestroyed(destroyRef)` over manually unsubscribing in `ngOnDestroy` — make sure every long-living subscription is cleaned up on destroy one way or the other. The same goes for any other kind of listener (DOM event listener, `broadcast` subscription, socket.io handler, etc.): whenever you start listening, register the matching cleanup in `ngOnDestroy`.

#### Template Function Calls

Never call a getter, method, or function directly inside a template binding (`{{ }}`, `[input]`, `@if`, `@for`, etc.) if it parses JSON, constructs a new object/array, or does any other non-trivial computation — the call re-runs on every change detection cycle, not just when whatever it actually depends on changes. This applies to a plain method call with arguments (e.g. `someMethod(this.selected())`) exactly as much as to a zero-arg getter. With `OnPush`, a getter/method that additionally returns a **new reference** each time triggers child re-renders on every check, since Angular sees a different `@Input` value. Compute once — via a signal-based `computed()`, or via a setter / `ngOnChanges` for non-signal state — and have the template read a stable value or signal instead of invoking the computation itself.

```typescript
// wrong — new object reference on every change detection cycle
get parsedSchema(): any { return JSON.parse(this.option.schema); }

// correct — parsed once when the input changes
set option(val: any) {
    this._option = val;
    this.parsedSchema = val.schema ? JSON.parse(val.schema) : {};
}
get option(): any { return this._option; }
public parsedSchema: any = {};
```

```typescript
// wrong — rebuilds the full grouping from scratch on every change detection cycle
public itemsFor(group: string): Item[] { return this.groupItems(this.allItems)[group] ?? []; }
// template: @for (item of itemsFor(activeGroup()); track item.id)

// correct — grouping memoized once; computed() only re-evaluates when activeGroup() changes
private _grouped: Record<string, Item[]>;
private get grouped(): Record<string, Item[]> { return this._grouped ??= this.groupItems(this.allItems); }
public activeGroupItems = computed(() => this.grouped[this.activeGroup()] ?? []);
// template: @for (item of activeGroupItems(); track item.id)
```

### Reusable System Components

The `src/systemcomponents/` library provides base components that other components extend to inherit shared behavior instead of reimplementing it.

- `system-input-*` components extending `SystemInputGeneric` (see **Two Way Binding Components** below) get `focus()` for free — just keep `#input` on the native control if you override the template.
- Action-set items within `componentsetcomponents` implement the `ActionSetItemI` interface (`src/objectcomponents/interfaces/objectcomponents.interfaces.ts`) — extend `ObjectActionSetItemBase` rather than implementing it from scratch.
- A reactive modal — one that emits its result via `output()` — should extend the shared reactive-modal base class rather than hand-rolling the response/lifecycle boilerplate.

### Two Way Binding Components

Forms — new and existing — use template-driven `ngModel` binding with `SystemInputGeneric`-based controls. Do not use Signal Forms (`@angular/forms/signals`), even though Angular 22 recommends them for new forms.

Any new system component with two-way binding — not just `system-input-*` fields — must extend `SystemInputGeneric<T>` (`src/systemcomponents/components/systeminputgeneric.ts`, selector `system-input-generic`) and register its provider with the `ngModelProvider(type)` factory function exported from that same file, instead of hand-writing the `NG_VALUE_ACCESSOR` provider object. `SystemInputGeneric` is itself a concrete component rendering a default text `<input>` and implements the `ControlValueAccessor` boilerplate (`value`, `onChange`, `onTouched`, `registerOnChange`, `registerOnTouched`, `writeValue`), a `disabled = input(false)`, and a `focus()` method. `focus()` resolves a `viewChild` bound to a template reference variable named `#input` — a subclass that overrides the template (different input type, e.g. a `<select>` or checkbox) must keep `#input` on its native `<input>` / `<select>` / `<textarea>` element for `focus()` to keep working.

```typescript
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

@Component({
    selector: 'system-input-foo',
    templateUrl: '../templates/systeminputfoo.html', // omit entirely to reuse SystemInputGeneric's default text-input template
    providers: [ngModelProvider(SystemInputFoo)],
    standalone: false,
})
export class SystemInputFoo extends SystemInputGeneric<string> {
}
```

```html
<input #input class="slds-input" [ngModel]="value()" (ngModelChange)="onChange($event)"/>
```

For older components not yet on this base class, implement `ControlValueAccessor` directly with a `WritableSignal` for internal value — see `src/systemcomponents/components/systeminputcomponent.ts`.

### Documentation

Always type function/method parameters, return values, and property declarations with concrete types or interfaces — never `any`, including as a placeholder to "type it properly later" or because the value's shape isn't known yet (use `unknown` plus a narrowing check, or define the interface, instead). Precise types are what let the IDE and other developers understand a function's inputs and output without needing to read its implementation.

Every component class gets a single-line JSDoc comment directly above the `@Component` decorator describing what it does.

```typescript
/**
 * schema-driven table editor that renders an array of objects as editable rows
 */
@Component({ … })
export class SystemJsonArray { … }
```

If the component implements `ControlValueAccessor`, start the description with `ngModel two way binding component -`.

Every property and method gets a single-line JSDoc comment — document everything, with `@param` for method parameters. No `@returns`, no multi-line prose. This applies to every new or touched property/method without exception, including `private` members, one-liners, and properties whose name already seems self-explanatory (e.g. `public isLoading = signal<boolean>(false);` still gets a comment) — a missing JSDoc line is a violation of this rule, not an acceptable omission for a "small" or "obvious" member.

```typescript
/**
 * holds the current array of row objects
 */
public items: WritableSignal<any[]> = signal<any[]>([]);

/**
 * removes the row at the given index
 * @param index
 */
public removeRow(index: number): void { … }
```

When a method has surprising behavior, keep the single line focused on what a caller needs to know to use it safely: its purpose, plus that behavior (a confirm prompt, an immediate save, a side effect on another property). Leave out the *why*, the internal mechanics of how that behavior is implemented, cross-references to which other method it mirrors, and design history — that belongs in a commit message or an inline comment at the exact line it explains, not repeated above the function.

```typescript
/**
 * customize (copy) the current main fieldset into a new one, warning first if there are unsaved changes, then save and switch to it
 */
public duplicateMainFieldset(): void { … }
```

See `src/systemcomponents/components/systemcarousel.ts` as the canonical reference.

### Design and Styling

**SLDS** (`slds-*` classes) is the styling system for the whole app — build UI out of existing SLDS classes and utilities rather than writing custom CSS. Refer to existing components for spacing, grid, and form-element patterns before inventing a new one.

**Mobile-first** — design for mobile display sizes and responsive behavior from the start of the design phase, not as something bolted on after the desktop layout is done.

**No component styles** — components never declare `styles` or `styleUrls` in `@Component`, and templates carry no inline `style` attributes for static styling. When custom CSS is unavoidable, it goes into the global stylesheets: a shared file under `assets/css/imports/` (imported by both `assets/css/slds1/spicecrm.css` and `assets/css/slds2/spicecrm.css`), or the per-SLDS-version files under `assets/css/slds1/` and `assets/css/slds2/` when the styling differs between versions. Colors come only from CSS variables, never fixed hex values.

### HTML Templates

**Angular 17+ control flow** is used everywhere — `@if`/`@else-if`/`@else`, `@for`/`@empty`, `@switch`/`@case`/`@default`. Do not use `*ngIf`, `*ngFor`, or `ngSwitch` directives.

Use self-closing tag syntax for any component or element that does not project content via `ng-content`.

```html
<system-button-icon icon="add"/>
```

**Labels** are never hardcoded strings — use `<system-label label="LBL_FOO"/>` in templates or `language.getLabel('LBL_FOO')` in code. Every new label needs both English and German translations.

**Use existing labels** — before adding a new label, check whether an existing generic one already covers the case:
- Empty list: `MSG_NO_RECORDS_FOUND`
- Prompt to make a selection: `LBL_MAKE_SELECTION`

**Keep templates logic-free** — move complex logic into the component class; a template should only handle display and basic bindings.

**No magic numbers** — use constants or enums instead of hardcoded strings/numbers, e.g. `USER_ROLES.ADMIN` instead of `1`, as long as the value is reused (see **Constants Only for Reusable Values**).

### Modals

When the modal component and the component that triggers it are declared in the **same NgModule**, use `modal.openStaticModal(ComponentClass)` — pass the component class directly (import it like any TS class). This works whether that NgModule is statically bundled into the root `SpiceUI` module or lazy-loaded on demand (`src/include/`, `src/modules/`, etc.), since by the time the triggering component runs, its whole containing module — including any modal declared alongside it — is already loaded. What actually breaks it is crossing module boundaries: never pass a component class belonging to a *different* lazy-loaded module than the caller's own, since that module's chunk may not be loaded yet.

Also use `openStaticModal()` whenever the modal belongs to one of the **initial/static modules** imported directly in `src/spiceui.ts` (e.g. `objectcomponents`, `systemcomponents`) — these are part of the main bundle and always already loaded, regardless of which module the caller itself lives in or whether the caller is lazy-loaded.

```typescript
this.modal.openStaticModal(ObjectFieldTranslationsModal, true, this.injector).subscribe(ref => { … });
```

Otherwise use `modal.openModal('ComponentName')`, which resolves the component by name via `metadata` and handles the not-found case with a toast.

```typescript
this.modal.openModal('ObjectFieldTranslationsModal').subscribe(ref => { … });
```

**Modal `self`** — every modal component declares the reference the modal service sets as `public self: ComponentRef<this>;` (with its JSDoc line) and closes with `this.self.destroy()`. Always type it `ComponentRef<this>`, never with the class name (`ComponentRef<MyModal>`).

**Modal observable completion** — when a modal emits a value back to its caller through a `response` property, use the `output()` API (`public response = output<T>();`) rather than a manual `Subject`/`EventEmitter`. `output()` completes the observable automatically on modal destroy, so there's no need to call `response.complete()` in the modal or `modalRef.response.unsubscribe()` in the caller.

### Lazy Module Loading

A lazy-loaded module (under `src/include/`, `src/modules/`, or `src/custom/`) must never statically import another lazy-loaded module — that defeats lazy loading and can cause load-order or circular-dependency issues. Load it dynamically through the system dynamic component mechanism instead — the same metadata-driven resolution `SystemDynamicRouteInterceptor` uses for routes.

**Never import from `src/extensions/`** — code outside `src/extensions/` (core, `src/include/`, `src/modules/`, `src/services/`, etc.) must not import anything from it, not even an interface or constant (e.g. `../../../extensions/modules/landingpages/interfaces/landingpages.interfaces`). Extensions depend on the core, never the other way round. When both sides need the same type or constant, declare it in the consuming module's own `.interfaces` file or in a shared location the extension imports from.

### Naming Conventions

#### Directories

- Under `src/`, all directory names are lowercase, letters only.
- An Angular module directory can have these subdirectories:
  - `templates/` — component templates
  - `fields/` — module field components
  - `components/` — module components
  - `interfaces/` — module interface file
  - `actions/` — module action components
  - `directives/` — module directives
  - `pipes/` — module pipes

#### Files

- All file names are lowercase, letters and dots only.
- **Modules** — named as the module directory name prefixed with `module`, e.g. `modulereporter`.
- **Components, fields, pipes, and actions** — named as the component class in lowercase, e.g. `reporterdetailview`.
- **Interfaces** — named as the module directory name followed by `.interfaces`, e.g. `reporter.interfaces`. Every interface and type alias of a module is declared and exported there, never inside a component, service, pipe or directive file, even when only one file uses it. The same applies to the backend: PHP interfaces go into an `interfaces/` subdirectory with the matching namespace.
- **Services** — named as the module directory name followed by `.service`, e.g. `reporter.service`.
- **Directives** — files under `src/directives/directives` have the same name as the class with the `Directive` suffix removed, e.g. class `SystemTitleDirective` → file `systemtitle`.
- **Pipes** — named the same as the class followed by `.pipe`, e.g. `formatdate.pipe`.

#### Variables

Variable names start with a lowercase word, then the rest of the name in camelCase — e.g. `hasFieldSet` starts with `has` followed by `Field` and `Set` in camelCase.

#### Classes

- **Modules**: start with `Module` in camelCase, followed by the rest of the name in camelCase, e.g. `ModuleReportsDesigner` (`Module` + `Reports` + `Designer`).
- **Components**: every part of the class name in camelCase, e.g. `QuillEditorContainer` (`Quill` + `Editor` + `Container`).
- **Fields**: start with `field` in lowercase, followed by the rest of the name in camelCase, e.g. `fieldRichText` (`field` + `Rich` + `Text`).
- **Directives**: camelCase name followed by `Directive`, e.g. `SystemTitleDirective` (`System` + `Title` + `Directive`).
- **Pipes**: camelCase name followed by `Pipe`, e.g. `ObjectAddressesPipe` (`Object` + `Addresses` + `Pipe`).
- **Interfaces**: camelCase name followed by `I`, e.g. `MapOptionI` (`Map` + `Option` + `I`).
- **Services**: camelCase name followed by `Service`, e.g. `NotificationService` (`Notification` + `Service`).

#### Selectors

Every component defines a `selector` in its `@Component` decorator, even one that is only rendered dynamically (resolved by name from metadata or opened as a modal).

## Configuration-Driven UI

The UI layout (which components appear where, with what config) is stored in the database and loaded via `metadata`. The **Workbench** (`src/workbench/`) is the admin tool for editing this configuration. `componentconfig` fields on admin components are JSON strings that `parseComponentConfig()` inflates into objects. The `AdministrationConfigurator` component uses a `fields` array (JSON schema–driven table editor) plus a `dictionary` binding to configure its items.

When building an `AdministrationConfigurator` component, check whether the config item has an associated load task and, if so, include it in `componentconfig` via `reloadTaskItems` so it reloads on save — e.g. `sysuicustomroutes` has a load task named `routes`: `componentconfig = {"reloadTaskItems": ["routes"]}`.

**Deploying component configuration SQL** — collect all SQL changes for a configuration update into a single file, double-check the version and package are correct, then create a Change Request, upload the file, and run the SQLs against the reference system.

**Every config row needs `version` *and* `package`.** The reference export selects by both, so a row written with `version = NULL` is invisible to it: it is wiped from the target on the next reference reload while every versioned row survives. A row that keeps vanishing "for no reason" after a reload is almost always an unversioned row, not something deleting it. Set the version on every insert and carry it through `ON DUPLICATE KEY UPDATE`, then check nothing was missed:

```sql
SELECT id, component FROM sysuiobjectrepository WHERE package = '<package>' AND (version IS NULL OR version = '');
```

`sysuiobjectrepository` is the easiest one to get wrong, because the rows already in it are often unversioned themselves — so copying a neighbouring row copies the defect. `syslanguagelabels` and `syslanguagetranslations` are the only config tables with no version/package columns at all.

**A component resolved by name needs a `sysuiobjectrepository` row** mapping the component name to the `sysuimodulerepository.id` of the NgModule that declares it — that is every field type mapping target, actionset item, componentset component, modal opened with `openModal()` and dashlet. Without it the slot renders "Component &lt;Name&gt; Missing" and the console logs `misconfiguration for component <Name> in object repository`. The same text with no console line means a stale lazy chunk instead, which needs an `ng serve` restart. To find every broken reference at once:

```sql
SELECT a.name actionset, a.module, i.component FROM sysuiactionsetitems i JOIN sysuiactionsets a ON a.id = i.actionset_id LEFT JOIN sysuiobjectrepository o ON o.component = i.component WHERE o.id IS NULL AND i.component IS NOT NULL AND i.component <> '';
```

## Backend Overview (api/)

The PHP backend (`api/`) is a SugarCRM-derived codebase on **PHP 8.2**, using **Slim 4** for REST routing. It's a separate stack from the Angular frontend above — Claude touches it far less often, so this section stays focused on the essentials.

- **Autoload**: PSR-4, defined in `api/composer.json`. Root namespaces: `SpiceCRM\includes\` → `api/include`, `SpiceCRM\modules\` → `api/modules`, `SpiceCRM\custom\` → `api/custom` (site-specific overrides, mirroring the non-custom tree).
- **Module layout**: each feature area (`SpiceUI`, `SpiceDictionary`, `SpiceAttachments`, etc.) is a directory under `api/include/`, conceptually parallel to the frontend's `src/include/` add-ons. Common subdirectories within a module:
  - `api/controllers/` — REST controller classes
  - `api/extensions/` — one file per controller, registering a `$routes` array (`method`, `route`, `class`, `function`, `options`, `parameters`)
  - `schedulerjobtasks/` — background/cron job classes
- **`api/modules/`**: SugarCRM-style module-per-business-object directories (`Accounts`, `Contacts`, etc.) — the older bean/vardef layer that business objects are defined in, distinct from the `api/include/` feature-module layer above.
- **File header**: every PHP file starts with the `/***** SPICE-HEADER-SPACEHOLDER *****/` placeholder comment — keep it on new files.
- No automated test suite exists for the backend either.

### PHP Coding Standards

#### PHP Code Style

- Follow PSR-12 formatting conventions throughout the PHP backend (brace placement: methods/functions/classes on their own line, control structures on the same line; spacing; naming).
- **Control flow braces**: a standalone `if` without `else` may skip braces and stay on one line only when both the condition and the single statement are short (e.g. `if ($id === null) return false;`, `if (!$row) continue;`). When the line gets long (around 100 characters or a compound condition), use braces with the statement on its own line. A `throw` is always braced, never a one-liner.

```php
# short: one line
if (!$row) continue;

# long condition: braces
if (!self::matches($scope['aclAction'], $component['aclAction']) || !self::matches($scope['adminAction'], $component['adminAction'])) {
    continue;
}

# throw: always braces
if (!AdministrationAccess::isAdministrator($req)) {
    throw new ForbiddenException('No administration privileges.');
}
```
- Every method/function docblock must document all parameters (`@param`), the return value (`@return`) and every exception that can leave it (`@throws`). That includes the exceptions it throws itself and the ones that pass through from a method it calls without catching them, e.g. a `NotFoundException` from a factory or an `Exception` from `new DateInterval()`. Write one `@throws` line per exception class, naming the class and when it is thrown. A method that catches everything it calls lists none. When a change makes a method throw, also add the `@throws` line to every caller the exception passes through.

```php
/**
 * the calendar of the given bill cycle
 * @param string $billCycleId
 * @return CycleCalendar
 * @throws NotFoundException when the bill cycle does not exist
 * @throws InvalidArgumentException when its cron expression is invalid
 */
```
- **Bean variable type hints**: when a bean class is initialized into a variable and has its own defined class (e.g. `$user` holding a `User` bean), add a `/** @var User $user */` line directly above the variable — this applies wherever the type isn't otherwise obvious to the IDE (e.g. it comes back from a generic `SpiceBean::retrieve()` / factory call rather than a `new User()`).

```php
/** @var User $user */
$user = SpiceBean::retrieve('Users', $userId);
```

- **Dynamically available methods**: when a class calls a method that is not defined in the class itself but is known to be available at runtime (e.g. injected/imported from a plugin, trait magic, or `__call` dispatch — such as `System` gaining `frontend_url()` from a plugin), document it with an `@method` tag on the class docblock so the IDE and other developers can see it exists.

```php
/**
 * @method frontend_url
 */
class System
{
```

#### Defining APIs

Each module registers its own REST endpoints:

```
<module>/
  api/controllers/   # REST controller classes — the actual endpoint logic
  api/extensions/    # one file per controller, registering its $routes array (method, route, class, function, options, parameters)
```

Slim resolves an incoming request's route to the `class`/`function` named in the matching `$routes` entry.

- **API responses**: give every API response a detailed description — for a new API up front, for an existing undocumented one as you come across it. For a successful response with no body, return `$res->withStatus(204)` at runtime and mark the response docs with `$openAPI->empty()`.
- **Swagger/route params**: fill in all route parameter attributes (description and examples) for complete Swagger documentation.
- **ACL checks**: when a route needs a specific ACL permission to run (e.g. creating an account needs `create`), check it as the very first thing in the controller method — before any other logic — with `SpiceACL::getInstance()->checkAccess($moduleName, $action)`, throwing a `ForbiddenException` if it fails.
- **Controller responsibility**: a controller method should only validate the request and check ACL permissions — no other logic. All actual handling (business logic, bean/database operations, building the response payload) is called from the controller and lives elsewhere: logic that belongs to a bean goes into that bean's class when the bean has its own class (e.g. `api/modules/Accounts/Account.php`); everything else goes into a handler class.

- **Namespaces**: always declare a namespace when defining a new class.
- **Naming**: variable names are camelCase, start with a lowercase letter, and are in English (e.g. `myNewVariable`).
- **Types**: declare types for variables, function arguments, and return values. For associative arrays with a fixed shape, document the structure with PHPDoc, e.g. `@param array{required: bool} $settings`.
- **String checks**: use `!empty($str)` to check whether a string field has content, not `isset($str)` — `isset` only checks for non-null, not non-empty.
- **Inline comments**: always use `#`, never `//`.

#### Administration APIs

An administration route is a route that declares `dictionaries` or has `options.adminOnly`. It is guarded by `AdministrationAccessMiddleware` (`api/include/Middleware/`) and checked by `AdministrationScopes` / `AdministrationAccess` (`api/modules/Administration/`). Apply these rules to every new administration route, and to every existing one you edit:

- **`scope` is the operation and is required**: exactly `read`, `edit` or `delete`. A route without one of these is never granted to an API user — the operation is never derived from the HTTP method. A route that writes is `edit` (or `delete`), even if it is a `GET`.
- **`dictionaries` lists every table the route writes, and every table whose data it returns**, including indirect writes (e.g. a relationship save that also writes its polymorphs and fields) and the custom twins (`syscustom…`, `sysuicustom…`, `syslanguagecustom…`) when the route can write or return them. Internal lookups the route only uses to do its work (e.g. reading domains to build a table) are not declared. The check only protects the declared tables, so an incomplete list grants changes nobody allowed. Use a placeholder such as `'{table}'` when the table comes from a path argument or query parameter — never let a route pick a table without declaring it.
- **`options.executesDDL`**: set it to `true` on every route that executes DDL, i.e. changes the database schema (creating or altering tables, columns or indexes, e.g. dictionary activation and repair). MySQL commits the open transaction implicitly on DDL, so callers that roll back a sequence of calls (the AI plan executor) must know which calls can no longer be undone. Never derive this from the route or tool name.
- **No `dictionaries` for routes with system-wide effects** (cache reset, packages, global repair): such a route stays admin only, and API users reach it only through `Administration:*`.
- **Admin component `componentconfig`**: `dictionary` or `dictionaries` lists only the tables the component really edits. Every listed table is granted for read, edit and delete, so never add a table the screen only reads (e.g. `sysmodules` for a fieldset screen) — that would let its users change it.
- **Admin component `aclaction`**: always set it. Without an ACL action only administrators can use the component's tables.
- **Admin checks inside controllers and handlers**: use `AdministrationAccess::checkAdministrator($req)` (throws `notAdmin`) or `AdministrationAccess::isAdministrator($req)` instead of `$current_user->is_admin`, and pass the request down to handlers, so users with the Administration ACL action of the route's dictionaries are let through. For a route that names its admin component (e.g. `{admincomponentid}`), use `AdministrationAccess::hasACLAccess($req, $aclAction)`.
- **Never grant administration routes through regular scopes**: extension scopes (`extension.scope`) and `*.*` are ignored for them; only `Administration:` scopes (`Administration:*`, `Administration:<aclaction>:*`, `Administration:<aclaction>:<adminaction>:*`, `Administration:<aclaction>:<adminaction>.<read|edit|delete>`) grant them.

#### Using cURL

Never call `curl_init`/`curl_setopt_array`/`curl_exec` directly. Always use `SpiceCurlWrapper` (`api/include/SpiceCurlWrapper/SpiceCurlWrapper.php`, request class `SpiceCurlRequest.php`) — it handles header/option setup, API request logging, and connection cleanup for you.

```php
$response = SpiceCurlWrapper::postRequest($url)
    ->setRouteAlias('alcatel_post_endpoint')
    ->setSsl($this->ssl)
    ->setPostFields($body)
    ->setBearerAuthorization($this->token)
    ->send();
$result = $response->getResponse();
```

#### Database Queries

SpiceCRM must run on MySQL, Oracle, and MSSQL — write SQL defensively so it stays portable across all three.

- **Prefer the bean API over raw SQL** — only write an SQL statement when there's no way around it. Reach for `SpiceBean::retrieve()`, `SpiceBean::get_list()`, `SpiceBean::get_linked_beans()` (`SpiceCRM\includes\SpiceBeans\SpiceBean`) first.
- **When SQL is unavoidable, keep it simple and cross-compatible**:
  - Functions: `count()`, `lower()`, `upper()`, `concat()`.
  - Clauses/statements: `SELECT`, `DISTINCT`, `WHERE`, `GROUP BY`, `ORDER BY`, `HAVING`, `UNION`, `UNION ALL`, `INSERT`, `UPDATE`, `DELETE`.
  - Operators: `IS NULL`, `IS NOT NULL`, `LIKE`, `NOT LIKE`, `=`, `>`, `<`, `>=`, `<=`, `!=`.
- **Dates** — never compute a current date/time or do date arithmetic in SQL; do it in PHP with `TimeDate` and bind the result:
  - `TimeDate::getInstance()->nowDb()` — current date+time (UTC) in DB format.
  - `TimeDate::getInstance()->nowDbDate()` — current date (UTC) in DB format.
  - `DBManagerFactory::getInstance()->now()` — a quoted current date/time string.
  - For interval math, use PHP's `DateInterval` and convert back with `TimeDate::asDb()`:
    ```php
    $dtObj = TimeDate::getInstance()->getNow();
    $dtObj->sub(new DateInterval('PT30M')); // subtract 30 minutes
    $calculatedDate = TimeDate::getInstance()->asDb($dtObj);
    ```
    See the PHP manual for `DateInterval` syntax.
- **Limiting results** — always go through `DBManagerFactory::getInstance()->limitQuery()` instead of a hand-written `LIMIT`/`ROWNUM`/`TOP` clause.
- **Forbidden** (this list will likely grow): `group_concat()`, `date_sub()`, `date_add()` — none are portable across MySQL/Oracle/MSSQL.
- **Special queries must be cross-platform too** — any query beyond plain select/insert/update/delete (upserts, `ON DUPLICATE KEY UPDATE`, JSON or string-aggregation functions, locking hints, paging, DDL, etc.) must run on MySQL, Oracle and MSSQL. Never ship a MySQL-only statement. Use the `DBManagerFactory::getInstance()` abstractions (`limitQuery()`, `now()`, …) or branch on the database type through the DB manager with one implementation per platform; if a platform cannot be supported, do the work in PHP instead of in SQL.

## Clean Code Guidelines

General good-practice principles that apply across both the frontend and backend.

### Naming: Clarity Over Brevity

- Be descriptive — names should reveal intent. Avoid `data`, `info`, `item`; prefer `userProfile`, `invoiceStatus`.
- Prefix booleans with `is`, `has`, or `should`, e.g. `isAuthorized`, `hasEmail`.
- Name functions with verbs, e.g. `calculateTotal()`, `validateForm()`.

### Functions: Do One Thing

- **Single responsibility** — a function should perform exactly one task. If its description needs "and", it's probably doing too much and should be split.
- **Small size** — aim for under 20 lines; longer usually means it's doing too much.
- **Arguments** — limit to 4 parameters; beyond that, pass an object or associative array instead, with its shape documented (see Documentation above / PHP array-shape docs above).

### Comments: "Why," Not "What"

- Let the code explain *what* it does through clear naming — comments shouldn't restate the obvious.
- Use comments only for the *why* — complex business logic or a decision that isn't obvious at a glance.

### No Hardcoded IDs

Never hardcode a record GUID, module name used as a lookup key, or other environment-specific ID directly in frontend or backend code. Resolve it at runtime (query by a stable business key, read it from metadata/config, or pass it in as a parameter) instead of baking in a value that only holds for one database or environment.

### DRY (Don't Repeat Yourself)

- Copy-pasting the same code twice is the signal to extract it into a shared function or service.
- Centralize shared logic so a single change doesn't require edits across many files.

### Constants Only for Reusable Values

Applies to the backend (PHP `const`) and the frontend (TS `static readonly`, exported `const`, enum members) alike. Declare a constant only when its value is, or may reasonably be, used in more than one place: a value several methods or files compare against, a key shared between code and configuration, a name other classes reference. A value used in one place only (a label key, a message, a pattern, a one-off name) is written inline where it is used; a constant around it only adds indirection and a doc comment. When a constant ends up used only once after a change, inline it.

```php
# wrong: the constant is used exactly once
private const FILES_ATTACHED_LABEL = 'LBL_AI_ASSISTANT_FILES_ATTACHED';
if ($message === '') $userMessage['labelKey'] = self::FILES_ATTACHED_LABEL;

# correct
if ($message === '') $userMessage['labelKey'] = 'LBL_AI_ASSISTANT_FILES_ATTACHED';
```

### Reuse Before You Build

Always look for a predefined method, service, or component before writing a new one — e.g. use `modelutilities.generateGuid()` instead of hand-rolling GUID generation.

## Git

**Commit message syntax**: `<change request number>: <FeatureOrModuleName> <what was done>`

e.g. `CR1002662: ObjectRepository new option "enum" in the config options`

**Bug commit syntax**: `<change request number>: Bug Fix: <bug description>`

e.g. `CR1002663: Bug Fix: date field resets to today when opening the edit view`
