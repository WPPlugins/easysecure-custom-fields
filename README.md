# EasySecure Custom Fields (v0.18.3)

Custom fields for WordPress post edit screens and options pages. Original code, written against WordPress APIs only. Prefix: `escf_` / `ESCF_`.

## Install

Copy the `easysecure-custom-fields` folder to `wp-content/plugins/` and activate it. Requires WordPress 6.0+ and PHP 7.4+.


## 0.18.3

Changed: all HTML the plugin returns to WordPress or prints for a field goes through `wp_kses()` with a list from `ESCF_Html::allowed()`. There are three: `embed` (what an oEmbed provider sends: a frame with a web address, a quote, links, pictures, audio and video), `field` (a field's printed value: the post list plus frames and responsive image attributes) and `block` (a block's output: `field` plus form controls and simple SVG). None allows scripts, style elements, event handlers or `srcdoc`. This covers the block render callback, the block preview route, `[escf_field]`, `escf_the_field()`, `escf_the_sub_field()`, the oEmbed field and its preview in the editor. Block Bindings now escapes text for every rich-text attribute (`content`, `text`, `caption`).

**Behaviour change:** `<script>` and `<style>` elements and event handler attributes written inside a block template or a block `render_callback` are removed. Enqueue scripts and styles instead. A theme that needs another element adds it with the filter:

```php
add_filter( 'escf/allowed_html', function ( $allowed, $context ) {
	if ( 'block' === $context ) {
		$allowed['dialog'] = array( 'class' => true, 'id' => true, 'open' => true );
	}

	return $allowed;
}, 10, 2 );
```

## 0.18.2

Changed: Local JSON saves only to a private folder, `wp-content/uploads/easysecure-custom-fields/json-{random}/`. The random part is made once and kept in the `escf_json_token` option, so the files cannot be fetched by guessing a path even on a server that ignores the `.htaccess` rule written next to them. Nothing is ever written to a theme and the `escf/json_save_path` filter is gone. Groups in a theme's `escf-json` folder are still read.

Changed: the editor's block routes (`block-form`, `block-values`, `block-preview`) show a post, term or user only to someone who may see it (`read_post`, a public taxonomy or `assign_terms`, `list_users`), and drop the others from what they return. A field no longer prints the title of a post the visitor may not read.

Changed: a block's template is always `escf-blocks/{slug}.php` in the active theme or its parent, found with `locate_template()` and checked to be a PHP file inside a theme folder. The "Theme template" setting, which let an admin choose the path, was removed.

Changed: the "hide on screen" rules add their CSS and script with `wp_add_inline_style()` and `wp_add_inline_script()` instead of printing `<style>` and `<script>` tags.

Removed: the code that moved data from the earlier build of this plugin and switched another plugin off on activation. Activating the plugin changes nothing outside it.

Added: the readme documents the services the map field (Google Maps) and the oEmbed field use.

## 0.17.1

Fixed: the findings of the WordPress Plugin Check tool. Added translators comments, explicit integer casts on numbers printed into HTML, `wp_is_writable()` in place of `is_writable()`, a `readme.txt` with the WordPress.org headers, and explanatory comments where code is safe by design (nonces checked by `nonce_ok()`, one-time migration queries, dynamic hook names that start with `escf/`). The `get_posts()` call in the editor no longer passes `suppress_filters`, which it did not need. Nothing changes for users.

## 0.16.5

Changed: the display name became **EasySecure Custom Fields** (admin menu: **EasySecure Fields**).

## 0.16.4

Changed: in the field group editor, each field type's settings are now on the same tab and in the same order as in ACF PRO. The top of General is Field type, Label, Name. Settings such as Allow null, custom values, file limits (Validation), and Stylised UI, toolbar, preview size, button label (Presentation) moved to the tab ACF uses. "Move to another group" is now at the bottom of General. Nothing about how fields are stored or shown on the edit screen changed.

## 0.16.3

Changed: in the field group editor, the list of sub fields (Repeater, Group) and the layouts (Flexible Content) now sit right under the field's Label, Name and Field type, as they do in ACF. Before, they were at the bottom of the General tab, below the preview and the other settings.

## 0.16.2

Fixed: a Rich Text Editor placed in a tab other than the first, in a collapsed row or in a closed accordion showed an empty Visual view (its text was saved, and the Code view showed it), because the editor started while its box was hidden. The editor now starts again when the box is shown.

Fixed: the post editor printed "Undefined array key id" for every page load, because WordPress's block editor asks for a theme's global styles, which have no id, and the REST field read one anyway.

## 0.16.1

Fixed: the Edit button on a field group saved by an older version (for example the two demo groups) showed "Undefined array key" warnings and then a fatal error, because the group editor expected settings that older groups do not have. A stored group is now filled in with the current defaults before the editor opens.

## What 0.16.0 added: more conditions, wrapper id, Block Bindings

### Four more conditional logic operators

Next to is equal to, is not equal to, is empty, is not empty and contains, a condition can now use:

| Operator | Passes when |
|---|---|
| does not contain | the other field's text does not include the value, or its ticked boxes do not include it (the exact opposite of contains; an empty field passes) |
| is greater than | the other field's value is a number above the number you give |
| is less than | the other field's value is a number below the number you give |
| matches pattern | the other field's value matches the regular expression you give (written like a field's own pattern setting, for example `^[A-Z]{3}$`) |

- Greater and less than compare as numbers (so 10 is more than 9), allow decimals, negatives and spaces, and never pass when either side is not a number. For ticked boxes and other lists, the condition passes when any item passes.
- A pattern that cannot be read never matches. The group editor refuses to save a pattern that is not valid, and a greater/less than rule whose value is not a number.
- The server and the browser give the same answer, with one difference: the server uses PHP's regular expressions and the browser uses JavaScript's. Plain patterns behave the same; features only one of them has may not. The group editor checks the pattern with PHP only. A pattern PHP reads but the browser cannot (the browser is stricter about stray backslashes) counts as not matching in the browser, so the field stays hidden there; keep patterns simple, and test them in the editor.

### Wrapper id

Presentation tab: **Wrapper id** sets the HTML id of the box around a field, for your own CSS or script. Letters, numbers, dashes and underscores only (anything else is removed), up to 60 characters. It is added to top-level fields only. Fields inside repeaters, flexible content and groups of rows are left without it, since the same id would repeat.

### Allow access in Block Bindings

Presentation tab: **Allow access in Block Bindings** lets a paragraph, heading, image or button block show a field's value, using WordPress's Block Bindings API (WordPress 6.5+). The source is `easysecure-custom-fields/field`:

```html
<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"easysecure-custom-fields/field","args":{"key":"subtitle"}}}}} -->
<p>Shown if the field is empty</p>
<!-- /wp:paragraph -->
```

- `key` is the field name. `post_id` is optional; without it the block's own post is used.
- **Off by default.** A field that is not switched on gives nothing, so private data can't be pulled into a page. Rows, galleries, groups, clones and relations (post, page link, relationship, taxonomy, user, map) cannot be switched on, nor can layout types such as message and tab.
- Only text fields and similar single values are offered. Images give the address (`url`), alt text and title; links give the address, target and text; choices give their label; true/false gives Yes or No; rich text keeps safe markup.
- The visitor must be allowed to see the post. A draft, or a password-protected post, shows nothing unless the visitor could open it anyway.
- An empty field leaves the block exactly as written. Values are escaped, so a value with `<b>` shows as text, not bold.
## What 0.15.0 added: revisions and validation in the browser

### Field values in revisions

For every post type that keeps revisions, the values of a post's top-level fields are saved on each revision, so going back to an earlier version brings the fields back with it.

- **Making revisions:** a save that changes the post's content or fields makes a revision with the values on it. A save that changes only the fields makes a revision too (WordPress alone would skip it). A save with nothing changed makes none.
- **One revision per editor save:** the block editor saves the post and then its meta boxes a moment apart. A fields-only save within 15 seconds of a revision by the same person, with the same title, content and excerpt, adds its values to that revision instead of making a second one.
- **Restoring:** Restore This Revision on the Revisions screen puts the field values back as well as the content. A revision made before this version kept values leaves the fields as they are. A field that had nothing stored at the time is removed again.
- **Comparing:** the Revisions screen lists each field whose value differs, with its label. Lists and rows show as indented lines, so a changed row stands out.
- **What is covered:** top-level fields that store a value, on posts. Options pages, users and terms have no revisions in WordPress. A field named like a post column (`post_title` and so on) is left out. The `escf/revision_fields` filter changes the list for a post.

### Validation in the browser

The rules each field already had (required, minimum and maximum length, pattern, number limits, email, URL, date, time, colour, row, image and item counts) are now also checked before the page is sent, with the same messages the server uses. The server still checks everything again, so the browser check is a convenience, not a gate.

- **Classic editor and other forms** (profile, term edit, options pages): the form is not sent while a field has a problem. The messages appear under the fields and in a list at the top, the tab, accordion, collapsed row or page of rows holding the first problem opens, and focus goes to it. A message goes away as soon as its field is corrected.
- **Save Draft is never held up**, so a half-finished post can always be kept.
- **Block editor:** while a post that is already live (published, scheduled or private) has a field with a problem, Update is locked and a notice with a "Show me" button says why. Fixing the field unlocks it. A draft is not locked, because the block editor gives a draft's Publish button no safe place to hold it; publishing a draft with a bad field is still caught by the server, which does not save that field and shows the message after the save.
- Fields hidden by conditional logic are skipped, as on the server. Fields in a row you add are checked too.
- A pattern the browser's regular expressions cannot read is left to the server.
## What 0.14.0 added: full post type and taxonomy settings

On the Post Types and Taxonomies forms (EasySecure Fields > Post Types / Taxonomies), below the basics, collapsible sections hold the rest. Every setting you never touch keeps WordPress's own default, so types and taxonomies saved by earlier versions register exactly as before; the form shows what that default is.

**Post types**

| Section | Settings |
|---|---|
| Visibility and menu | Publicly queryable, exclude from search, show in navigation menus, show in the admin bar, can be exported; admin menu (its own menu, hidden, under a built-in menu, or under another of your post types); what happens to its items when their author is deleted (WordPress default, delete, or keep) |
| Attach taxonomies | Existing taxonomies, such as categories and tags, to use on the type |
| REST and URLs | REST base; query variable (empty for the slug, `0` for off; names WordPress already uses are refused) |
| Capabilities | Capability type: `post` or `page` for the usual permissions, or your own, such as `event`, for a separate set (`edit_events`, `publish_events` ...). Administrators are given the new capabilities automatically, once, so a custom type cannot lock the site's owners out; give them to other roles yourself |
| Labels | Thirty-four labels: names, add / edit / view wording, not-found messages, featured image wording, the "item updated" messages and more |

**Taxonomies**

| Section | Settings |
|---|---|
| Visibility and menu | Publicly queryable, show in the admin menu, show in navigation menus, allow a tag cloud, show in quick edit; the box on the edit screen: WordPress default, radio buttons (one term), or none |
| REST | REST base |
| Capabilities | Names for `manage_terms`, `edit_terms`, `delete_terms` and `assign_terms`; empty keeps the standard permission. A name you type is given to administrators automatically |
| Labels | Twenty-nine labels, including the description texts shown on the term forms |

Labels left empty use the standard wording, which follows the singular and plural names you typed (the grey text in each box updates as you type). A label you fill in replaces just that one.

Notes:

- "Radio buttons" changes the classic editor's box; the block editor draws its own taxonomy panel from the REST API and keeps it. "None" hides the box in both editors.
- Taxonomies attached to a post type here are attached when WordPress starts up, after every plugin has registered its own, so a taxonomy from another plugin can be chosen too.
- Changing the capability type later changes who can edit the items you already have, so give other roles the new capabilities first.
- JSON export and import carry all of these settings; a file from an earlier version imports with the new settings left at WordPress's defaults.
## What 0.13.0 added: admin tools

### Options pages in the admin

EasySecure Fields > Options Pages creates a settings screen without code: title, menu title, slug, where it appears (its own menu, or under Settings, Tools, Appearance, Dashboard, Posts, Media or Users), who can edit it, icon and position. Show a field group on it with the "Options page" location rule. Pages registered in code are listed too, read-only, and win over a stored page with the same slug. A page's slug cannot change after creation. Stored pages are part of JSON export and import.

### Local JSON

Tools > Local JSON, off by default. Turned on, every field group built in the editor is also written to `{key}.json` in a private folder inside the uploads folder (`wp-content/uploads/easysecure-custom-fields/json-{random}/`, protected from direct access) on every save and delete. Files are only ever written there, never into a theme. The files hold only what differs from the defaults, so they stay short and diff well in git.

- The database stays the working copy. A file that was changed outside the editor (a deploy, a git pull) shows as **Sync available** on the Field Groups list, with a Sync button and a "Sync them all" link. A file for a group that is not in the editor yet shows as **Not imported**.
- A file is offered only when it differs from the editor copy **and** is newer (its `modified` time, or the file's time when it has none). An older file never overwrites an editor edit.
- A group registered in code is never changed by a file.
- Syncing imports the file into the editor; it does not write the file back.
- Files are readable by anyone who knows the address, like any theme file. Keep secrets out of default values.
- Post types, taxonomies and blocks are not part of local JSON; export them as JSON under Tools.

### PHP export

Tools > Export > "Show as PHP code", or the bulk action on the list, turns field groups (and options pages made in the admin) into `escf_register_field_group()` and `escf_register_options_page()` calls inside an `init` action, ready for a theme's functions.php. Settings that equal their defaults are left out, and registering the exported code gives back exactly the same group. Groups are exported as defined, with seamless clones left as clone fields.

### Bulk actions and sync on the Field Groups list

Tick groups (or "Select all" for what is showing), then: switch on, switch off, duplicate (works on groups from code too, making an editable copy), sync from JSON files, download as JSON, show as PHP code, or delete. Switching on and off and deleting only touch groups built in the editor; the rest are counted as skipped in the result message.

### Move a field to another group

In the field group editor, a top-level field has a "Move to another group" control. It moves the field as last saved to the end of another editor group, so save the group first if the field is new or changed. A name that already exists in the other group, or a group's last field, cannot be moved. Conditional logic that points at fields left behind needs a look afterwards.
## What 0.12.0 added: more settings for existing field types

Each is a key in code and a control in the field group editor. Every default keeps the old behaviour, so existing groups and values are unchanged.

| Type | Key | What it does |
|---|---|---|
| Select | `ui` | A searchable list (chips for several values) instead of the plain drop-down. |
| Select | `ajax` | With `ui`: only the chosen options are sent to the page; the rest are searched on the server as you type. Choices are matched on their label and value; 50 results at most. |
| Checkbox | `toggle_all` | A "Toggle all" box above the choices. |
| Checkbox | `allow_custom` | Editors can type a value that is not in the list. Custom values are cleaned and capped at 200 characters. |
| Checkbox | `save_custom` | With `allow_custom`: typed values join the list for later edits (kept in the `escf_saved_choices` option, by field name; fields at the top level of a group only). |
| Radio | `allow_null` | A "None" choice. |
| Radio | `other_choice`, `save_other_choice` | An "Other" choice with a text box, and keeping what was typed as a choice. |
| Button group | `layout` | `horizontal` (default) or `vertical`. |
| True / false | `ui`, `ui_on_text`, `ui_off_text` | An on / off switch with your own words beside it (Yes / No by default). `escf_the_field()` prints the same words. |
| Textarea | `new_lines` | `''` as typed (default: `escf_get_field()` returns the plain text), `br` or `wpautop` (returned as escaped HTML with line breaks / paragraphs), `none`. `escf_the_field()` follows it, with line breaks by default. REST always returns the stored text. |
| Range | `prepend`, `append` | Text before and after the slider. |
| Colour | `enable_opacity` | An opacity slider. A colour with opacity is stored as `rgba(r, g, b, a)`; the `rgba` return format reads the alpha. |
| Date time | `display_format`, `first_day` | The date is typed or picked in this format (such as `d/m/Y`) with a time box beside it. Stored as `Y-m-d H:i` either way. |
| Time | `display_format` | The time is typed in this format (such as `g:i a`) and stored as `H:i`. Typing `6:30 pm`, `18:30` or `9am` all work. |
| Rich text | `default`, `delay` | A default value, and "start the editor when clicked" (the editor starts on the first click in the box). |
| Taxonomy | `field_type` | `picker` (search box, default), `checkbox`, `radio`, `select` or `multi_select`. The appearance decides whether one or several terms can be chosen. Lists up to 500 terms. |
| Relationship | `elements` | `array( 'featured_image' )` shows each post's featured image in the lists. |
| Tab | `placement` | `left` puts the tab bar down the left of the fields (the first tab of a set decides). |
| Repeater | `collapsed` | The name of a sub field whose value becomes the row's title when the row is closed. |
| Repeater | `pagination`, `rows_per_page` | Show rows a page at a time (1 to 200, default 20). All rows stay in the form and are saved; only the display is paged. |
| Clone | `clone_layout` | `block` (default), `table` (fields side by side) or `row` (labels on the left). |

Not built: Google Map centre, zoom and height (there is no map picker; see below), Page Link "allow archives", and "allow null" on Post Object, Page Link, Taxonomy and User. For the last one, a field with `required` off can already be left empty; there is no forced-choice mode.
## What 0.11.0 added: media field limits

Image, File and Gallery fields take these settings (in the editor, or as keys in code):

| Key | Image | File | Gallery | What it does |
|---|---|---|---|---|
| `library` | yes | yes | yes | `all` or `uploaded` ("uploaded to this post"). Limits what the media picker lists only; it does not stop a value being saved from elsewhere. |
| `mime_types` | yes | yes | yes | Allowed file extensions, such as `'jpg, png'` or `array( 'pdf' )`. The picker lists only those types, and a file with another extension is refused. `jpg` and `jpeg` count as the same. Empty means any type the field takes (images only, for Image and Gallery). |
| `min_size`, `max_size` | yes | yes | yes | File size in MB (decimals allowed). |
| `min_width`, `max_width`, `min_height`, `max_height` | yes | no | yes | Image dimensions in pixels. |
| `preview_size` | yes | no | yes | `thumbnail` (default), `medium`, `large` or `full`: how the picked image looks in the editor. It does not change what `escf_get_field()` returns. |
| `insert` | no | no | yes | `append` (default) or `prepend`: where newly picked gallery images go. |

Leave a limit empty (or `0`) for no limit.

```php
array(
	'name'       => 'logo',
	'label'      => 'Logo',
	'type'       => 'image',
	'mime_types' => 'png, svg',
	'max_size'   => 2,       // MB
	'min_width'  => 400,
	'max_width'  => 2000,
	'preview_size' => 'medium',
)
```

Limits are applied twice: in the media picker (an item outside them is refused with a message) and again when the post is saved, so a changed form cannot get around them. A value the server rejects is not saved; the message shows under the field after the save, with the rest of the post saved normally. A gallery is checked image by image. Facts that cannot be read, such as the size of a file missing from disk or the dimensions of a file with no stored size, pass rather than blocking the save. Existing values are only checked when they are saved again.
## What 0.10.0 added: field group settings and location rules

### Group settings

Set in the editor (Group settings card) or in code with `escf_register_field_group()`:

| Key | Values | What it does |
|---|---|---|
| `active` | `true` / `false` | A group switched off shows nowhere and is left out of `escf_get_field()`, the REST API and `escf_get_field_groups()`. Nothing stored is deleted. The Field Groups list has a switch, and an Active / Inactive filter. |
| `menu_order` | whole number, default `0` | Lower numbers come first when several groups show on one screen. Equal numbers keep the order they were registered in. |
| `description` | text | A note for admins, shown in the Field Groups list. |
| `style` | `default`, `seamless` | Seamless removes the box and its header, so the fields sit on the page. |
| `position` | `after_title`, `normal`, `side`, `advanced` | `after_title` ("High (after the title)") draws under the title on the classic editor. The block editor has no such place, so the group goes to the top of the main column there. |
| `label_placement` | `top`, `left` | Left puts the label in a column beside the field. Applies to the group's own fields, not to sub fields. |
| `instruction_placement` | `label`, `field` | Instructions below the label (default) or below the field. |
| `hide_on_screen` | list of `editor`, `excerpt`, `discussion`, `comments`, `revisions`, `slug`, `author`, `format`, `page_attributes`, `featured_image`, `categories`, `tags`, `send_trackbacks`, `custom_fields` | Takes those parts off the post edit screen while the group shows. |

```php
escf_register_field_group( array(
	'key'                   => 'landing_extras',
	'title'                 => 'Landing page extras',
	'description'           => 'Only on pages that have child pages.',
	'menu_order'            => 5,
	'style'                 => 'seamless',
	'label_placement'       => 'left',
	'instruction_placement' => 'field',
	'hide_on_screen'        => array( 'excerpt', 'featured_image', 'discussion' ),
	'location'              => array( array(
		array( 'param' => 'page_type', 'operator' => '==', 'value' => 'parent' ),
	) ),
	'fields'                => array( /* ... */ ),
) );
```

Hide on screen, per editor:

| Item | Classic editor | Block editor |
|---|---|---|
| Excerpt, featured image, discussion, comments, page attributes, categories, tags | yes | yes (the editor's panel is removed) |
| Revisions, send trackbacks, format, author, slug | yes | not hidden: the block editor draws these itself |
| Custom fields | yes (meta box removed) | the meta box is removed too; not separately checked there |
| Content editor | yes | not hidden: there is no separate content field to take away |

Hiding only takes a part off the screen. Nothing stored is deleted, and posts still save normally.

### New location rules

| Rule | Values | Where it applies |
|---|---|---|
| Page type | front page, posts page, top level, parent (has children), child | post edit screens |
| Page parent | the parent's post ID (`0` for no parent) | post edit screens |
| Post category | a category slug | post edit screens |
| Post format | `standard`, `video`, ... | post types that support formats |
| Post taxonomy (term) | `taxonomy:slug`, such as `post_tag:featured` | post edit screens |
| Post template | a template slug | post edit screens (same slug as Page template) |
| Attachment type | `all`, `image`, `video`, `audio`, or a full mime type | the edit screen of a media file |
| Comment | `all`, or a post type | Comments > Edit; values are comment meta |
| Menu item | `all`, or a menu's slug | Appearance > Menus; values are post meta on the item |
| Current user | logged in, viewing the front end, viewing the admin | any screen |

Rules are checked when a screen loads and when it is saved. A rule on a template, parent, format or category is not re-checked while you change it in the editor; the group appears or goes after the save. `escf_get_field( 'name', $menu_item_id )`, `escf_get_field( 'name', 'comment_12' )` and `escf_get_field( 'name', $comment )` read those values.

### Limits

- Widget and menu-level (a field on the menu itself) rules are not built: WordPress gives no per-widget hook in the block widgets screen and no hook for menu-level fields.
- Attachment fields show on the media file's edit screen, not inside the media modal.
- Comment and menu item screens have no place for error messages, so an invalid field is skipped there and the others are saved.
- A menu with very many items can hit PHP's `max_input_vars` once each item carries fields; raise it if items stop saving.
## What 0.9.0 added: the theme API and hooks

### Looping over rows

```php
while ( escf_have_rows( 'team' ) ) {          // repeater, flexible content, group or clone
	escf_the_row();                           // move to the next row
	echo esc_html( escf_get_sub_field( 'name' ) );
	escf_the_sub_field( 'role' );             // prints escaped HTML

	while ( escf_have_rows( 'skills' ) ) {    // a sub field of this row: a nested loop
		escf_the_row();
		escf_the_sub_field( 'skill' );
	}
}
```

Flexible content: `escf_get_row_layout()` returns the layout key of the current row, and `escf_get_sub_field()` reads that layout's own fields. `escf_get_row_index()` counts from 1. Pass a second argument to loop over another post, an options page or a user: `escf_have_rows( 'links', 'option' )`. After leaving a loop with `break`, call `escf_reset_rows()`. Group and clone fields loop once.

### Other functions

| Function | What it does |
|---|---|
| `escf_get_field( $name, $post_id, $format )` | Third argument `false` returns the value as stored, with no return format. |
| `escf_get_field_object( $name, $post_id )` | The field's definition plus `value` and `target`. |
| `escf_get_field_objects( $post_id )` | The same for every field that applies, by name. |
| `escf_get_sub_field_object( $name )` | The same, for a sub field in the current row. |
| `escf_delete_field( $name, $post_id )` | Removes the stored value. |
| `escf_add_row( $name, $row, $post_id )` | Appends a row; returns its number (from 1). A flexible row needs `'_layout'`. |
| `escf_update_row( $name, $index, $row, $post_id )` | Changes the values you give in one row and keeps the rest. |
| `escf_delete_row( $name, $index, $post_id )` | Removes one row. |
| `escf_get_field_groups( [ 'post_id' => 12 ] )` | Field groups, or only those that apply to a target. |
| `escf_add_local_field_group( $group )` | Same as `escf_register_field_group()`. |

Values written with these functions are cleaned by the field type, like anything saved from a form.

### Shortcode

`[escf_field name="subtitle"]` prints a field of the current post as escaped HTML. `post_id="12"`, `"user_5"`, `"term_3"` or `"option"` pick another target. Fields that hold several values (repeaters, galleries) print what their type prints, often nothing: use a template for those. A visitor does not see fields of unpublished or password protected posts, or of users.

### Filters and actions

Value and field filters run from general to specific, as ACF's do: `escf/format_value`, then `escf/format_value/type=image`, then `escf/format_value/name=hero_image`. `$target` is what you pass to `escf_get_field()`: a post ID, `'user_5'`, `'term_3'` or `'option'`.

| Hook | Arguments | Use |
|---|---|---|
| `escf/load_field` | `$field` | Change a field when its group is registered, or return `false` to drop it. Add this filter *before* the group is registered (before `escf/init`). Must give the same result if run twice. |
| `escf/prepare_field` | `$field` | Change a field just before a form draws it, or return `false` to leave it out. |
| `escf/load_value` | `$value, $target, $field` | Change the stored value before it is formatted. |
| `escf/format_value` | `$value, $target, $field` | Change what `escf_get_field()`, `escf_get_fields()`, field objects, REST and the row loops return. Not applied to sub fields inside a repeater array you fetch whole. |
| `escf/update_value` | `$value, $target, $field` | Change a cleaned value just before it is stored. Runs for forms (posts, users, terms, options), `escf_update_field()` and the REST API. |
| `escf/validate_value` | `$valid, $value, $field` | Return a message (or `false`) to refuse a value a form just accepted. Runs for non-empty values only. |
| `escf/save_post` (action) | `$target` | After a form saved fields, for a post, user, term or options page. |

```php
// Show prices with a currency symbol everywhere.
add_filter( 'escf/format_value/name=price', fn( $v ) => '$' . number_format( (float) $v, 2 ) );

// Refuse a value on every form.
add_filter( 'escf/validate_value/name=username', fn( $ok, $v ) => preg_match( '/^[a-z0-9_]+$/', $v ) ? $ok : 'Lowercase letters, numbers and underscores only.', 10, 2 );
```

## 0.8.1

Fixed: an oEmbed field saved without a width or height was loaded as 100 pixels wide and tall, because an unset size (0) was treated as a value to clamp. Unset now stays unset. Found by checking that normalising a group twice gives the same result.

## What 0.8.0 added: the rest of the per-type options

| Type | Added |
|---|---|
| Taxonomy | **Create terms** (type a new name in the picker and press "Add"), **Save terms** (also set the chosen terms on the post, so they show in its own category box and in archives), **Load terms** (read the value from the post's own terms). |
| Date Picker | **Display format** (how the date is typed and shown while editing, with a calendar pop-up) next to the **Return format**, and **Week starts on**. The stored value is always `Y-m-d`. With "Browser default" the browser's own date input is used. Blocks always use the browser's input. |
| Tab | **Endpoint**: ends the tabs above it. Later tabs get their own bar, and fields between are always visible. |
| Accordion | **Multi-expand** (off by default: opening one closes the others beside it) and **Endpoint**. |
| Post Object, Page Link, Relationship | **Filter by terms**: only posts that have one of the chosen terms can be picked or saved. Relationship can also show a **term menu** above its list. |
| Flexible Content | Each layout has its own **Layout** (block / table / row), **minimum rows** and **maximum rows**. |
| Clone | **Fields to clone**: take some of the group's fields instead of all of them. Works for group and seamless display. |

Not built: left-hand tabs; a display format for Time and Date Time pickers (they use the browser's own pickers); an "other" choice on radio and checkbox; on / off labels for True / False; picking fields from several groups in one clone.

## What 0.7.0 added: every field type has its own settings

Choosing a type in the group editor now changes the form. A field has four tabs: **General** (label, name, type, a live preview, and what this type needs), **Validation** (required and the limits that apply), **Presentation** (instructions, placeholder, prepend / append, layout, width, CSS class) and **Conditional logic**. Group and Clone have no Validation tab, since they are never empty.

| Type | Settings added in 0.7.0 |
|---|---|
| Select, Checkbox, Radio, Button Group | Choices as text, one per line (`red : Red`). The default is picked from the choices. **Return value**: the value, the label, or both (`['value' =>, 'label' =>]`). |
| Date Picker, Date Time Picker, Time Picker | **Return format**: presets, or any PHP date format (`d/m/Y`, `j M Y, g:i a`). Stored values keep the same form. |
| Color Picker | Return a hex string or an RGBA array. |
| Image, File, Gallery | Return the ID, the URL, or an array (`id, url, title, alt, caption, filename, mime_type, width, height`). |
| Link | Return the link array or just the URL. |
| Post Object, Page Link, Relationship | **Post status** filter. Relationship can show or hide its search box and its post type menu. |
| User | Return an ID, a `WP_User`, or an array (`ID, user_login, user_nicename, display_name, user_email, user_url`). |
| Group, Repeater | Layout: **Block** (stacked), **Table** (columns, labels on the first row only) or **Row** (side by side, labels on every row). |
| Clone | **Display**: Group (one value under the field's name) or **Seamless** (the cloned fields join the group, each stored under its own name), with optional field label and name prefixes. |
| Text, Number, Email, URL, Password | **Prepend** and **Append** text around the input. |
| Message | How new lines are handled: line breaks, paragraphs or none. HTML is always escaped. |
| Rich Text Editor | Visual / Text tabs, Full / Basic toolbar. |
| oEmbed | Embed width and height. |

The REST API ignores return formats and always returns the stored value (IDs for relational and media fields), so a REST client sees the same thing whatever the setting.

Items from this list that 0.8.0 now covers: filtering a post picker by terms, saving a Taxonomy field's terms onto the post, and cloning chosen fields.

## What 0.6.0 added: redesigned admin screens

The Field Groups list is now a list of cards: title, key, the fields as icon chips, where the group appears in plain words ("Post type is Post and Post ID is 38"), its source (Editor, Code or JSON file), and Edit / Duplicate / Delete. Search by title, key or field name; filter by source when more than one source is present. Groups defined in code or JSON are marked Read-only; duplicate one to get an editable copy. Post Types, Taxonomies, Blocks and Tools share the same look, with a friendly empty state on each. Every box in the group editor now shows an example and a short explanation.

## What 0.5.0 added: every common field type, and a new group editor

**Group editor.** Fields are cards with an icon per type, a "Required" / "Conditional" badge, and an edit / duplicate / delete button. A field opens into tabs: General, Settings (the type's own options), Presentation and Conditional logic. Location rules and group settings sit in a side column; Save stays in view at the bottom. The field type is chosen from a drop-down with search and arrow-key selection, grouped as Basic, Content, Choice, Relational, Advanced and Layout. **Browse fields** opens a window with a description of every type.

**New field types (16).** Together with the earlier ones there are now 35.

| Field | Value from `escf_get_field()` | Notes |
|---|---|---|
| **Password** | the text | Stored as typed, *not* hashed. Meant for API keys, not login passwords. Never printed by `escf_the_field()` and never returned by the REST API. |
| **oEmbed** | the URL | `escf_the_field()` prints WordPress's embed for it (YouTube, Vimeo, ...), or a link when the provider is unknown. |
| **Button Group** | the chosen key | Like radio, shown as a row of buttons. |
| **Link** | `['url' =>, 'title' =>, 'target' =>]` | URL, link text, open in new tab. |
| **Post Object** | ID, or `WP_Post` | One or several posts; choose the post types. |
| **Page Link** | permalink, or ID | Same picker as Post Object. |
| **Relationship** | array of IDs, or `WP_Post[]` | Several posts, a search list beside the chosen list, drag to order, min / max. |
| **Taxonomy** | term ID, or `WP_Term` | Terms of one taxonomy, one or several. |
| **User** | user ID, or `WP_User` | One or several users, optionally limited to some roles. |
| **Date Time Picker** | `Y-m-d H:i` (site timezone) | |
| **Time Picker** | `H:i` | |
| **Google Map** | `['address' =>, 'lat' =>, 'lng' =>]` | Typed address and coordinates; `escf_the_field()` prints an embedded Google map. There is no click-on-the-map picker, because that needs a Google API key. |
| **Message** | (none) | Shows a note in the form. Stores nothing. |
| **Tab** | (none) | The fields after it, up to the next tab, belong to that tab. Fields before the first tab are always visible. |
| **Accordion** | (none) | The fields after it, up to the next accordion or tab, collapse under a header. "Open when the page loads" is a setting. |
| **Group** | `['street' => ..., 'city' => ...]` | Sub fields stored together in one value. |

The *return format* setting (ID / object, or URL / ID for Page Link) only changes what `escf_get_field()` returns. The REST API always returns IDs.

The pickers search through `admin-ajax.php` (action `escf_picker_search`, nonce-protected), so sites with thousands of posts or users stay usable. A picker only offers what the signed-in user could already see in WordPress: posts they can read, users only with the `list_users` capability, terms only with the capability to assign them. Saved values are checked again on save (the post, user or term must exist and match the field's post types / roles / taxonomy).

A tab or accordion that holds a field with a validation error opens by itself when the page loads.

Changes to older types: the URL field and Link no longer turn text such as "not a url" into a valid-looking address; it is now rejected. Date and Color are now labelled Date Picker and Color Picker (their type names are unchanged).

Limits: tabs and accordions are drawn inside one field group (not across groups). A Group's "required" setting does nothing; mark its sub fields required instead. oEmbed shows a preview only for what is already saved. Inside a block the colour picker and rich text editor are plain inputs, as in 0.4.

## What stage 4 added: user and term screens, blocks, REST API

### User and term screens

New location rules in the group editor:

| Rule | Matches |
|---|---|
| **User screen** | All user screens, Add New User, Edit another user, or Your own profile |
| **Role of the user being edited** | The Edit user and Profile screens, for that role |
| **Taxonomy** | The Add and Edit screens of terms in that taxonomy |

- **Users:** a failed validation stops the save, and WordPress shows our messages in its own error list. The typed values stay in the form.
- **Terms, add form:** a failed validation stops the term from being created, and the message appears in the form's notice area.
- **Terms, edit form:** WordPress has no hook to stop an edit, so valid fields are saved, invalid ones are skipped, and their messages show under the fields.
- Values are stored as user meta and term meta. Read them with `escf_get_field( 'phone', 'user_5' )` or `'term_12'`, or pass a `WP_User` / `WP_Term`.

### Blocks

1. **EasySecure Fields → Blocks → Add New.** Give it a title; the slug follows. The block is named `easysecure-custom-fields/{slug}`.
2. Click **Add field group** on the block. It opens the group editor with the rule "Block is equal to easysecure-custom-fields/{slug}" already set. Several groups can target one block.
3. Insert the block in the editor. It shows the same form as a meta box; **Preview** shows the front-end HTML.
4. Output comes from the theme template `escf-blocks/{slug}.php` (in the active theme or its parent; a `escf/block_template` filter may return another PHP file, but only one inside a theme folder is used). Without one, the block prints each field's own HTML.

```php
// escf-blocks/hero-banner.php   —  $fields holds formatted values, $block the block's name, slug and title
?>
<section class="hero">
	<h2><?php echo esc_html( $fields['heading'] ); ?></h2>
	<?php foreach ( $fields['buttons'] as $button ) : ?>
		<a href="<?php echo esc_url( $button['link'] ); ?>"><?php echo esc_html( $button['label'] ); ?></a>
	<?php endforeach; ?>
</section>
```

From code: `escf_register_block( array( 'slug' => 'hero', 'title' => 'Hero', 'render_callback' => function ( $fields, $block, $is_preview ) { ... } ) )`.

The values are saved in the post content as a block comment (`<!-- wp:easysecure-custom-fields/hero {"data":{...}} /-->`) and are sanitised again every time the block renders, so edited content can't put unsafe markup on the page. A value that fails validation is treated as empty.

**Block limits**

- Colour fields inside a block are plain hex inputs, and rich text fields are plain text boxes that accept the same HTML (the editor canvas is an iframe, where those widgets can't start).
- Blocks have no inner blocks and no front-end scripts of their own.
- Renaming a field in a group means existing blocks no longer find its old value.
- Deleting a block definition leaves its saved content in posts; the block shows nothing until it is registered again.

### REST API

Switch on **Show these fields in the REST API** for a field group. Then:

- Posts, terms and users get an `escf` object: `GET /wp/v2/event/18` returns `{ "escf": { "team": [...] } }`. This works for post types and taxonomies that have `show_in_rest` on.
- **Writing:** `POST /wp/v2/genre/3` with `{ "escf": { "blurb": "..." } }`. Only the fields you send are touched. Values go through the same sanitising and validation as the admin forms; if any field is invalid the request fails with `400 escf_invalid` and a message per field, and nothing is stored. WordPress has already checked that the caller may edit the post, term or user.
- **Options pages:** `GET /easysecure-custom-fields/v1/options/{page}` (public) and `POST` (needs the page's capability).
- **Definitions:** `GET /easysecure-custom-fields/v1/groups` lists the exposed groups' field definitions (needs `edit_posts`).

Fields in groups that are not switched on are never returned or accepted. Anyone who can read a post, term or user can read these values, so leave the setting off for private data.

## What stage 3 added: repeater, flexible content, gallery, clone

| Field | What it does | Value you get from `escf_get_field()` |
|---|---|---|
| **Repeater** | Rows of the same sub fields. Add, remove, collapse, drag to reorder. Minimum and maximum rows, custom button text. | `[ ['name' => 'Ann', 'role' => 'dev'], ... ]` |
| **Flexible Content** | Rows that each pick one of several layouts, every layout with its own sub fields. | `[ ['_layout' => 'hero', 'heading' => '...'], ... ]` |
| **Gallery** | Several images, added from the media library and dragged into order. Minimum and maximum images. | `[ 21, 20, 19 ]` (attachment IDs) |
| **Clone** | Re-uses another field group's fields as one nested block. | `['street' => '...', 'city' => '...']` |

Repeaters can sit inside repeaters and layouts, up to three levels from the group's own fields.

```php
foreach ( (array) escf_get_field( 'team_members' ) as $member ) {
	echo esc_html( $member['full_name'] );
}

foreach ( (array) escf_get_field( 'page_blocks' ) as $block ) {
	get_template_part( 'blocks/' . $block['_layout'], null, $block ); // 'hero', 'text', ...
}
```

In PHP, a repeater sub field is just another field definition under `sub_fields`; a flexible content field has `layouts`, each with a `key`, `label` and `sub_fields`; a clone has `clone_group` (a field group key); a gallery uses `min` / `max` for the image count.

**Storage.** Each container is saved as one array in a single meta key (or `escf_opt_` option), so it stays readable without this plugin. The trade-off is that sub fields can't be searched with `meta_query`. The form posts rows keyed by an ID rather than a number, which is why rows can be added, removed and reordered without renaming inputs.

**Stage 3 limits**

- Validation messages for a container are joined into one message under the field (for example "Row 2: URL must be a valid URL"). The row's own inputs are not individually highlighted.
- Rich text fields inside a container become a plain text box that accepts the same HTML, because the visual editor can't be started on rows added in the browser.
- Sub field names can't start with an underscore (`_layout` is reserved for flexible content).
- Removing a layout from a flexible content field hides existing rows that used it, and they are dropped the next time the post is saved.
- Clone shows the cloned group as one nested block, stored under the clone field's name. "Seamless" cloning, where the cloned fields appear as if they belonged to the group, is not built.
- A large repeater can exceed PHP's `max_input_vars` (1000 by default), and PHP then silently drops the extra form fields. Raise it in `php.ini` if you expect big forms.

## What stage 2 added

Under the **EasySecure Fields** menu:

- **Field Groups**: a visual editor. Add, edit, reorder (drag), duplicate and delete fields; per-type settings; choices; conditional logic; location rules with AND / OR; group position and priority. Groups defined in code or JSON are read-only in the list but can be duplicated into an editable copy.
- **Post Types**: create custom post types (labels, slug, icon, menu position, archive, hierarchy, REST / block editor, supports). The slug is locked after creation.
- **Taxonomies**: create custom taxonomies and attach them to any post type.
- **Tools**: export and import field groups, post types and taxonomies together in one JSON file. Imported items become editable.

Post types and taxonomies are stored in the `escf_post_types` and `escf_taxonomies` options and registered on `init`. Groups built in the editor are stored in `escf_groups_db`; 0.1.x installs move their imported groups there automatically.

Deleting a post type or taxonomy removes only its definition. Posts and terms stay in the database but are not reachable until it is registered again.

## What stage 1 includes

| Area | Status |
|---|---|
| Field groups defined in PHP or JSON | Yes |
| Location rules (post type, page template, post status, post ID, user role, options page; AND / OR) | Yes |
| Field types: text, textarea, number, range, email, url, date, color, select (single / multiple), checkbox, radio, true_false, image, file, wysiwyg | Yes |
| Validation: required, minlength, maxlength, pattern, min, max, email / url / date / hex colour checks | Yes |
| Conditional logic (live in the browser and enforced on save) | Yes |
| Options pages (top-level or under another menu) | Yes |
| JSON export / import (Tools screen) | Yes |
| Template functions | Yes |
| Visual field group editor, post type and taxonomy builders | Yes (stage 2) |
| Repeater, flexible content, gallery, clone | Yes (stage 3) |
| User and term screens, Gutenberg blocks, REST API | Yes (stage 4) |
| All common field types, searchable type picker, tabbed group editor | Yes (0.5.0) |

## Register a field group

Call it on the `escf/init` action (or `init`), from a plugin or your theme's `functions.php`.

```php
add_action( 'escf/init', function () {

	escf_register_field_group( array(
		'key'      => 'event_details',
		'title'    => 'Event Details',
		'location' => array(
			array(                                   // OR group
				array( 'param' => 'post_type', 'operator' => '==', 'value' => 'event' ),   // AND rule
			),
		),
		'fields'   => array(
			array(
				'name'      => 'start_date',
				'label'     => 'Start date',
				'type'      => 'date',
				'required'  => true,
				'wrapper'   => array( 'width' => 50 ),
			),
			array(
				'name'      => 'is_paid',
				'label'     => 'Paid event',
				'type'      => 'true_false',
				'message'   => 'This event costs money',
				'wrapper'   => array( 'width' => 50 ),
			),
			array(
				'name'        => 'price',
				'label'       => 'Price (AUD)',
				'type'        => 'number',
				'min'         => 0,
				'required'    => true,
				'conditional' => array(
					array( array( 'field' => 'is_paid', 'operator' => '==', 'value' => '1' ) ),
				),
			),
			array(
				'name'    => 'level',
				'label'   => 'Level',
				'type'    => 'select',
				'choices' => array( 'beginner' => 'Beginner', 'pro' => 'Pro' ),
			),
		),
	) );

	escf_register_options_page( array(
		'slug'  => 'site-settings',
		'title' => 'Site Settings',
	) );

	escf_register_field_group( array(
		'key'      => 'site_settings',
		'title'    => 'Contact',
		'location' => array( array( array( 'param' => 'options_page', 'operator' => '==', 'value' => 'site-settings' ) ) ),
		'fields'   => array(
			array( 'name' => 'contact_email', 'label' => 'Contact email', 'type' => 'email', 'required' => true ),
			array( 'name' => 'brand_color',   'label' => 'Brand colour',  'type' => 'color' ),
		),
	) );
} );
```

### Field options

All types: `name` (lowercase letters, digits, underscore), `label`, `type`, `instructions`, `required`, `default`, `placeholder`, `wrapper` (`width` 1–100, `class`), `conditional`.

| Option | Used by |
|---|---|
| `minlength`, `maxlength`, `pattern` (a regex without delimiters) | text, textarea, email, url |
| `rows` | textarea, wysiwyg |
| `min`, `max`, `step` | number, range |
| `choices` (`value => label`), `layout` (`vertical` / `horizontal`) | select, checkbox, radio |
| `multiple`, `allow_null` | select |
| `message` | true_false (checkbox text), message (the note) |
| `media_buttons` | wysiwyg |
| `post_types` (list of slugs) | post_object, page_link, relationship |
| `taxonomy` (slug) | taxonomy |
| `roles` (list of slugs) | user |
| `multiple`, `min`, `max` | post_object, page_link, taxonomy, user (relationship is always multiple) |
| `return_format` (`id` / `object`; `url` / `id` for page_link) | post_object, page_link, relationship, taxonomy, user |
| `open` | accordion |
| `sub_fields` | repeater, group |

### Conditional logic

A list of OR groups, each a list of AND rules: `array( 'field' => 'name', 'operator' => '==', 'value' => 'x' )`.
Operators: `==`, `!=`, `empty`, `!empty`, `contains`, `!contains`, `>`, `<`, `matches` (a regular expression; see 0.16.0). Values are compared as strings; test a `true_false` field with `== 1`. A field hidden by its condition skips its "required" check. A rich text (wysiwyg) field can be hidden by a condition but doesn't update other fields live.

## Read values in templates

```php
$start = escf_get_field( 'start_date' );          // current post
$email = escf_get_field( 'contact_email', 'option' );
escf_the_field( 'level' );                        // prints escaped HTML
$all   = escf_get_fields( 123 );
escf_update_field( 'price', 25, 123 );            // sanitises, then saves
```

`escf_get_field()` returns a native value where it can: `number` → int/float, `true_false` → bool, `checkbox` / multi-select → array of keys, `image` / `file` → attachment ID. `escf_the_field()` always prints escaped HTML. Raw values are stored as plain post meta (key = field name) and as `escf_opt_{name}` options, so they are readable without this plugin.

## JSON files

Put `*.json` files in your theme's `escf-json/` folder, or import them under **EasySecure Fields → Tools**. A theme folder is only read. If the same key exists in code and in JSON or an import, the code version is used.

## Add a field type

```php
class My_Slider_Field extends ESCF_Field {
	public $type  = 'slider';
	public $label = 'Slider';
	public function render( $field, $value, $name, $id ) { /* print the input */ }
}
add_action( 'escf/register_types', function () {
	ESCF_Registry::register_type( new My_Slider_Field() );
} );
```

Override `sanitize()`, `validate()`, `format_value()` and `output()` as needed.

## Known limits (stage 1)

- If a field fails validation, that field is not saved. The message and the rejected input show under the field the next time the edit screen loads (in the block editor, after a reload), and stay until the next save of that post or for 5 minutes.
- Options page slugs are cleaned to lowercase letters, digits and underscores (`my-settings` becomes `my_settings`), and `options_page` location rules are cleaned the same way. The admin URL uses `escf-options-` plus the cleaned slug.
- A page template change in the editor only takes effect for location rules after the post is saved.
- Uninstalling removes the stored definitions (groups, post types, taxonomies) but never saved field values, posts or terms.
- Importing a group whose key already exists in code stores it, but the code version is the one used until the code registration is removed.
- Conditional logic in the editor can only point at other fields in the same group, and rich text fields can't drive live conditions.
- Field name collisions across groups are resolved by first match.
