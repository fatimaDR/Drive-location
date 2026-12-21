# Drive location: WordPress child theme

Child theme of [Exotic Cars](https://github.com/NIDACADEMY/car-rental-theme) for **Drive location**, a car rental agency in Ksar El Kebir, Morocco.

The parent theme updates itself from GitHub and would overwrite any change made inside it, so every site-specific change lives here.

## What it does

- **WhatsApp-only booking.** The parent's online booking and Stripe payments are switched off. Visitors fill in a reservation request form. The request is saved in the admin (Your Cars → Reservation requests) and the agency is emailed. The visitor is then sent to WhatsApp with the request already written.
- **Agency details in one place.** Appearance → Customize → Agency & WhatsApp holds the WhatsApp number, address, hours, map link, documents, deposit, conditions and similar details. Nothing is invented: an empty field is hidden from visitors, and signed-in admins see a dashed "To fill in" marker instead.
- **Car cards and car pages.** They gain an air-conditioning field, availability, "Book via WhatsApp" buttons, and the agency's real conditions in place of the demo text.
- **Content.** The homepage, About, Contact, Services, Rental conditions and FAQ pages, plus promotions and testimonials. Testimonials are shown only when the customer agreed.
- **Local SEO.** Meta descriptions, Open Graph tags and schema.org `AutoRental` data, built only from the details filled in.

The parent's functions can't be overridden, so the theme changes its output through shortcode wrapping, `do_shortcode_tag` filters and the `orego_car_main_html` filter.

## Files

| Path | Role |
| --- | --- |
| `functions.php` | Loads the `inc/` files, enqueues `assets/ecc.css` and `assets/ecc.js`. |
| `inc/settings.php` | Customize → Agency & WhatsApp fields and helpers (`ecc_opt()`, `ecc_fill()`). |
| `inc/whatsapp.php` | Builds every `wa.me` link and message; floating, header and footer buttons. |
| `inc/cars.php` | Car cards and car pages. |
| `inc/request.php` | Reservation request form (`[ecc_request_form]`, replaces `[orego_booking]`). |
| `inc/content.php` | `[ecc_home]`, `[ecc_about]`, `[ecc_contact]`, `[ecc_services]`, `[ecc_conditions]`, `[ecc_faq]`, promotions, testimonials. |
| `inc/seo.php` | Titles, descriptions, sharing tags, structured data. |
| `tools/configure-site.php` | One-time site setup (see below). |
| `tools/shot.mjs` | Takes a screenshot of a page and reports horizontal overflow. |

## Requirements

- WordPress with PHP 8.0 or later.
- The parent theme **Exotic Cars** in `wp-content/themes/exotic-cars/`.
- The **Elementor** and **GTranslate** plugins (Appearance → Import demo installs them).
- For `tools/shot.mjs`: Node.js 22 or later and Google Chrome in `C:/Program Files/Google/Chrome/Application/`.

## Installation

1. Install the parent theme Exotic Cars and run its demo import (Appearance → Import demo).
2. Copy this repository to `wp-content/themes/exotic-cars-child/`.
3. From the WordPress root folder, run the setup script. It activates the child theme and keeps the parent's Customizer settings. It also sets the MAD currency, the pages and the menus, turns the intro screens off and removes the demo ratings and posts. It is safe to run again.

   ```sh
   php wp-content/themes/exotic-cars-child/tools/configure-site.php
   ```

   On XAMPP for Windows, use `C:/xampp/php/php.exe` in place of `php`.
4. Fill in Appearance → Customize → Agency & WhatsApp.

## Checking changes

There is no build step and no test suite. To check the PHP syntax:

```sh
for f in functions.php inc/*.php tools/*.php; do php -l "$f"; done
```

To check a page visually, take a screenshot (add `m` at the end for phone emulation):

```sh
node tools/shot.mjs http://localhost/your-site/ home.png 1366 900
node tools/shot.mjs http://localhost/your-site/ home-phone.png 390 844 m
```

The script prints any element that sticks out horizontally. For phone widths, use it instead of `chrome --headless --window-size`: Chrome's minimum window width crops the page.

## License

GNU General Public License v2 or later, like the parent theme.
