# Reading the code: a guide for beginners

You have just started with PHP, MySQL, JavaScript, HTML or CSS and want to
understand or change shopRex? This guide follows one page through the code,
then explains the techniques you will meet, each with a place where you can see
it. You don't have to read it in one go.

Every class and function also has a comment that says what it does and what it
is for, and comments inside longer functions explain their steps. Comments are written in English.

- [How a page comes about](#how-a-page-comes-about)
- [What is where](#what-is-where)
- [PHP: signs that look strange at first](#php-signs-that-look-strange-at-first)
- [Classes and objects](#classes-and-objects)
- [MySQL](#mysql)
- [Security: the rules that always count](#security-the-rules-that-always-count)
- [HTML, CSS and JavaScript](#html-css-and-javascript)
- [Your first change](#your-first-change)
- [Finding errors](#finding-errors)

## How a page comes about

A browser asks for an address (the **request**), the server sends back a page
(the **response**). Somebody opens `/search?q=shirt`:

1. **Web server.** There is no file called `search`. The rules in
   [.htaccess](../.htaccess) hand everything that isn't a real file to
   [index.php](../index.php). This is called a *front controller*: one entrance
   for all pages.
2. **Start.** `index.php` loads [src/bootstrap.php](../src/bootstrap.php): the
   configuration, and an *autoloader*, which finds the file of a class by its
   name. `ShopRex\Core\Router` is in `src/Core/Router.php`.
3. **Route.** [src/routes/web.php](../src/routes/web.php) is a list of
   addresses. This line says who is responsible:
   ```php
   $router->get('/search', [SearchController::class, 'index']);
   ```
4. **Controller.** `index()` in
   [SearchController](../src/Controllers/Storefront/SearchController.php) reads
   the search words from the request, has a *service* find the products and
   passes the result to a view.
5. **View.** [src/Views/storefront/search/index.php](../src/Views/storefront/search/index.php)
   is HTML with small pieces of PHP that insert the data. The theme adds the
   header and footer.
6. **Response.** The finished HTML goes to the browser. PHP forgets everything
   and starts from zero with the next request. What has to last is in the
   database or in the *session* (data the server keeps for one visitor, who is
   recognized by a cookie).

The separation into data (model), display (view) and the part in between
(controller) is called **MVC**. It lets you change the look without touching
the calculation, and the other way round.

## What is where

| Folder | Content |
|---|---|
| `src/routes/` | Which address leads to which controller |
| `src/Controllers/` | One class per area; short, without calculations of their own |
| `src/Services/` | The actual work: prices, stock, emails, invoices |
| `src/Models/` | One class per important table, e.g. `Product`, `Order`, `Cart` |
| `src/Views/` | HTML templates of the shop and the back office |
| `src/Core/` | The foundation: router, request, response, session, database |
| `src/Payment/` | PayPal, Stripe and the other ways to pay |
| `src/Support/` | Small tools that know nothing about the shop |
| `src/Cli/` | The command line, `bin/shoprex` |
| `lang/` | All texts, one file per language |
| `sql/` | The tables (`schema.sql`) and their later changes |
| `assets/` | CSS, JavaScript and libraries for the browser |
| `tests/` | Programs that try out the shop automatically |

## PHP: signs that look strange at first

| You see | It means |
|---|---|
| `$a ?? 'x'` | `$a`, or `'x'` if `$a` doesn't exist or is null |
| `$a ?: 'x'` | `$a`, or `'x'` if `$a` is empty (also `0` and `''`) |
| `$ok ? 'yes' : 'no'` | short if/else that gives a value |
| `$order?->total` | null instead of an error if `$order` is null |
| `fn ($p) => $p['name']` | a small function without a name that returns one value |
| `function () use ($x) {}` | the same with several lines; `use` takes variables along |
| `[$a, $b] = $list` | puts the entries of an array into variables |
| `[...$list, 'x']` | a new array with everything from `$list`, and `'x'` |
| `match ($x) { 1 => 'a', default => 'b' }` | picks a value, like a tidy `switch` |
| `?string` | text or null |
| `int\|string` | one of these types |
| `(int)$value` | makes a whole number of it; text that isn't a number becomes 0 |
| `===` | equal in value *and* type; `==` has surprises, so it is rarely used |
| `@unlink($file)` | no warning if it fails, because the next line deals with it |
| `<?= $x ?>` | short for `<?php echo $x ?>` |
| `SomeClass::class` | the full name of a class as text |

Functions for lists appear in many places: `array_map()` changes every entry,
`array_filter()` keeps some of them, `array_column()` takes one column out of
rows. Look them up at <https://www.php.net/manual/en/>, for example
<https://www.php.net/array_map>.

## Classes and objects

A **class** is a blueprint, an **object** is built from it with `new`.
`$this->name` belongs to this object, `self::LIMIT` and `SomeClass::run()` to
the class itself (`static`, `const`).

- `public` may be used from everywhere, `private` only inside the class. What is
  private can be changed without looking anywhere else.
- `final` means that no other class builds on this one, `readonly` that a value
  never changes after it was set.
- An `interface` is a promise: every class with `implements PaymentGateway` has
  the functions listed there, so the checkout can work with PayPal, Stripe and
  others without knowing the details.
- `__construct()` runs when an object is built. This short form, which you will
  see everywhere, creates the property `$this->pdo` and fills it at once:
  ```php
  public function __construct(private readonly \PDO $pdo)
  {
  }
  ```

Classes don't build what they need themselves, they get it handed in. That is
called **dependency injection**. The parts are put together in
[src/container.php](../src/container.php); a controller asks for a service with
`$this->container->make(ProductListing::class)`.

Comments that start with `/**` are called **PHPDoc** and are read by editors
too. `@param` describes what goes in, `@return` what comes out, `@throws` which
errors can occur and `@var` what a variable holds. For arrays they say more than
PHP itself can:

| You see | It means |
|---|---|
| `string[]` | a list of texts |
| `array<string, int>` | texts as keys, whole numbers as values |
| `array<string, mixed>` | texts as keys, different kinds of values; usually a row of a table |
| `array{name: string, price?: float}` | exactly these keys, `price` may be missing |

## MySQL

The tables are described in [sql/schema.sql](../sql/schema.sql).

- **Foreign keys** connect tables. `ON DELETE CASCADE` deletes a product's
  options together with the product, `ON DELETE SET NULL` only clears the
  reference.
- **Prepared statements**: the query has question marks, the values follow
  separately. Never put a value into the SQL text yourself:
  ```php
  $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
  $stmt->execute([$id]);
  $product = $stmt->fetch(); // one row, or false
  ```
- **Transactions** (`beginTransaction()`, `commit()`, `rollBack()`) make several
  changes one: all of them or none. An order without its items must not exist.
- **Locks**: two customers buy the last shirt at the same moment.
  `SELECT ... FOR UPDATE` makes the second one wait until the first is done.
  Another way is a condition in the change itself: `UPDATE ... SET stock = stock - 1
  WHERE id = ? AND stock >= 1`, then `rowCount()` tells whether it worked.
- **Changing tables**: change `schema.sql` for new shops and add
  `sql/upgrade-X.XX.sql` for existing ones, see
  [CONTRIBUTING.md](../CONTRIBUTING.md#versioning).

## Security: the rules that always count

Everything that comes from a browser can be forged: addresses, form fields,
hidden fields, cookies, file names.

| Danger | What it is | What the code does |
|---|---|---|
| SQL injection | somebody types SQL into a field | prepared statements, always |
| XSS | somebody types HTML or JavaScript, and others get to see it | `e($text)` around every output in a view |
| CSRF | another website sends a form in your name | `csrfField()` in every form, `requireCsrf()` in every function that changes something |
| Foreign data | somebody changes `?id=5` to `?id=6` | the query also asks for the customer's id |
| Stolen database | somebody reads the table of accounts | passwords only as `password_hash()`, links only as a hash of their token |
| Trying out passwords | a program tries thousands | `RateLimiter` stops after a few attempts |
| Dangerous uploads | a file that the server would run | new random name, type checked by content, folders in which nothing runs |

Checks in the browser (`required`, JavaScript) are a convenience for honest
visitors. The ones in PHP are those that count.

## HTML, CSS and JavaScript

**HTML** says what something *is*: `<button>` for actions, `<a>` for links,
`<label for="...">` for the name of a field, `<h1>` to `<h3>` for headings in
the right order. People who can't see the page depend on it. Attributes that
start with `aria-` add what HTML can't say, e.g. that a menu is open.

**CSS** says what it looks like. The shop uses [Bootstrap](https://getbootstrap.com/docs/5.3/),
whose classes do most of the work (`mb-3` is space below, `col-lg-6` half the
width on large screens), and adds a little in `assets/css/style.css`. The back
office has its own `assets/css/admin.css`.

**JavaScript** makes things more convenient, in plain files without a build step:

- `document.querySelectorAll('.x')` finds elements,
  `element.addEventListener('click', ...)` reacts to something.
- A view passes data on in attributes: `data-sort-url="..."` is
  `element.dataset.sortUrl` in JavaScript.
- `fetch()` asks the server for something without loading the page again.
- Text goes into the page with `textContent`, not `innerHTML`, for the same
  reason as `e()` in PHP.

The best place to look things up is <https://developer.mozilla.org>.

**After a form.** A page that changed something answers with a redirect to
another page (*Post/Redirect/Get*). Otherwise reloading it would send the form
again. The message "Saved" waits in the session until the next page shows it:
`$this->flash('success', ...)`.

**Stop early.** Most functions first deal with what can go wrong and leave, so
that the actual work isn't wrapped in many `if`s:

```php
if ($csrfFailure = $this->requireCsrf()) {
    return $csrfFailure;
}
```

A single `=` inside an `if` is on purpose here: store the result *and* check
whether there is one.

## Your first change

A page at `/hello` that greets by name:

1. In `src/routes/web.php`, next to the other lines, and a matching `use` at the
   top of the file:
   ```php
   $router->get('/hello', [HelloController::class, 'show']);
   ```
2. `src/Controllers/Storefront/HelloController.php`:
   ```php
   <?php

   namespace ShopRex\Controllers\Storefront;

   use ShopRex\Core\Controller;
   use ShopRex\Core\Request;
   use ShopRex\Core\Response;

   /** GET /hello?name=... */
   final class HelloController extends Controller
   {
       /** Greets the visitor by the name in the address. */
       public function show(Request $request): Response
       {
           return $this->render('hello', ['name' => (string)$request->get('name', ''), 'pageTitle' => __('hello.title')]);
       }
   }
   ```
3. `src/Views/storefront/hello.php`:
   ```php
   <?php /** @var string $name From the address, so never print it without e() */ ?>
   <h1><?= e(__('hello.title')) ?></h1>
   <p><?= e(__('hello.text', ['name' => $name])) ?></p>
   ```
4. The texts in `lang/en.php`, `lang/de.php` and `lang/fr.php`:
   ```php
   'hello.title' => 'Hello',
   'hello.text' => 'Nice to see you, {name}!',
   ```
5. Open `/hello?name=Kim`. Then try `/hello?name=<b>Kim</b>`: thanks to `e()`,
   the signs are shown instead of making the text bold.

## Finding errors

- `php -l file.php` tells whether the syntax is right.
- `bin/shoprex route:list` shows all addresses, `bin/shoprex doctor` checks the
  installation.
- PHP writes errors into the error log of the web server.
- In the browser, F12 opens the developer tools: *Console* shows errors in
  JavaScript, *Network* every request with its answer.
- The [tests](../CONTRIBUTING.md#tests) tell whether everything else still works.

Next: [CONTRIBUTING.md](../CONTRIBUTING.md) for the rules of this project, and
[claude_architecture.md](../claude_architecture.md) for how each part works in
detail. It was written for an AI assistant, but people can read it as well.
