# Developer kit

Free tools for people who make add-ons and styles for XenForo.

| | |
|---|---|
| Add-on ID | `ForumForge/DevKit` |
| Current version | 1.0.0 |
| Requires | XenForo 2.3 and PHP 8.0 or newer |
| Download | https://forumforge.org/resources/78/ |
| Guide | https://forumforge.org/guides/developer-kit/ |
| Support | https://forumforge.org/threads/31953/ |

## What it does

- **Page inspector:** click any part of a page to see its CSS classes, the rules that set its look, the style properties in those rules and the templates it comes from. It also lists the PHP classes and templates that made the page.
- **Class search:** find a PHP or CSS class of XenForo or an add-on by any part of its name, with its methods, its short name and the add-ons that extend it.
- **Release checker:** finds missing phrases, template modifications that no longer match, clashes with other add-ons, things left behind after uninstalling, and code that needs a newer version of PHP or XenForo.
- **Speed checker:** shows how many queries and how much time each add-on adds to a page.
- **Demo filler:** fills a test forum with members, threads, replies, pictures and reactions, and removes them again.

Each tool can be turned off. Only administrators with the permission "Use the developer kit" see any of them.

## Install or upgrade

Download the zip, go to **Add-ons** in your admin panel, click **Install/upgrade from archive** and upload it. Don't use GitHub's "Download ZIP" button: that file has a different layout.

## Where to find it

- On the forum: the button in the bottom corner
- **Tools > Developer kit** in the admin panel: class search, release checker, speed checker and demo filler
- **Setup > Options > [ForumF] Developer kit**: the settings
- Command line: `php cmd.php ff-devkit:check Vendor/AddOn`

## Working on the code

The repository is the add-on folder, `src/addons/ForumForge/DevKit`. The templates, phrases and JavaScript are in `_files`. `php _files/build.php` writes the XML in `_data` from them. The files in `_files/js` go in the `js` folder of the forum.

## Licence

Do anything you like with it: use it, change it, share it, sell it or build your own add-on from it. You don't have to ask or give credit. The legal text is [MIT No Attribution](../LICENSE).
