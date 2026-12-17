=== MMI Tools for WooCommerce ===
Contributors: musicmannstudios
Tags: woocommerce, product images, bulk edit, admin columns, media library
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product pictures you can drag, Products list columns you choose, and bulk edits of hundreds of products that don't time out.

== Description ==

The product edit screen shows your product pictures as small squares with no names. Changing the main picture means opening the media window and finding the same picture again. Finding a product's picture in the Media Library means guessing its file name.

MMI Tools for WooCommerce fixes both, inside WooCommerce's own Product image and Product gallery boxes. It also lets you choose what the Products list shows, so the columns you need fit on one screen, and it makes bulk changes to hundreds of products safe.

= Move pictures between Product image and the gallery =

* Drag any gallery picture onto the **Product image** box. It becomes the main picture, and the old main picture moves into the gallery in its place.
* Or hover a gallery picture and click its **star**. The star button also works from the keyboard and on touch screens.
* Drag the product image into the gallery, to any position. It becomes a gallery picture and Product image is left empty.
* Changed your mind? Click **Undo**. Nothing is saved until you click Update, exactly like WooCommerce's own gallery reordering.

= See what each picture is =

* Under the product image: the file name (click it to copy), dimensions, file size, attachment ID, whether it has alt text, and a link that opens it in the Media Library.
* A **List** view for the gallery shows the same details for every picture, and still lets you drag to reorder. In the usual **Thumbnails** view, hover a picture to see its file name.

= Choose the columns of the Products list =

* Add columns: product fields (regular and sale price, sale dates, stock quantity, backorders, weight, dimensions, total sales, product type, catalog visibility, tax status and class, virtual, downloadable), ID, slug, last modified, author, short description, menu order, any taxonomy such as a product attribute or shipping class, or any custom field, shown as text, a number, a price, a date, yes or no, or a picture.
* Remove columns, put them in any order, and give any column your own heading.
* Set each column's width. When the columns don't fit the screen, keep their widths and scroll the list sideways instead of squeezing every column.
* Sort by the custom fields you add, and by regular price, sale price, sale dates, stock quantity, weight and total sales among the product fields. Products without a value stay in the list, at the end.
* The layout is for everyone. Each person can still hide a column just for themselves, with WordPress's own Screen Options boxes.
* Works the same on the Posts, Pages, Media (list view) and Users lists.
* Everything is in the list's own **Screen Options** panel, so you see the list while you change it.

= Bulk changes to hundreds of products, without timing out =

WordPress changes every selected product in one request when you bulk edit, publish, trash, restore or delete. Each product's save also runs everything WooCommerce and your other plugins do when a product changes, so a few hundred products can run past your server's time limit. The page hangs, the store can stop answering while it does, and you can't tell which products were changed.

* When Bulk edit (publishing, for example), Move to Trash, Restore or Delete permanently would change more than 20 products, MMI Tools changes them a few at a time instead, with a progress bar and the time left.
* It rests between steps so shoppers keep getting served, and slows down by itself when the server is busy.
* Pause, continue or stop at any time. Stopping leaves the products not yet reached exactly as they were.
* Each product is changed through WordPress's own bulk edit, so WooCommerce's bulk edit fields (price, stock, shipping class and more) and other plugins' are saved just as before.
* Products that weren't changed are listed with the reason (someone else is editing it, you aren't allowed to, or the server stopped while saving it), with a link to each.
* Select more than one page of products: check every row on the page and click **Select all … products in this list**.
* Close the page and the change pauses; open the Products list again and click **Continue** to pick it up where it left off.

= Light and private =

* Loads only on the product edit screen, the Products list and the lists whose columns you manage.
* Adds no database tables. The column layouts are one setting, and a list with no layout is drawn exactly as before. A bulk change keeps its progress in two settings, removed a week after it ends.
* Never contacts any outside service, and collects no data.
* Works with WooCommerce's classic product editor.

= Every tool in one place =

* **WooCommerce → MMI Tools** lists every tool the plugin adds, by the screen it works on, with a switch for each. The **Settings** link on the Plugins screen opens it.
* The same switches are also under **WooCommerce → Settings → Products → MMI Tools**.

== Installation ==

1. Install and activate WooCommerce.
2. In WordPress, go to **Plugins → Add New Plugin**, search for "MMI Tools for WooCommerce", then click **Install Now** and **Activate**.
3. Open any product. The new controls are in the Product image and Product gallery boxes.
4. To turn a tool off, go to **WooCommerce → MMI Tools**.

== Frequently Asked Questions ==

= When is the new product image saved? =

When you click Update (or Publish) on the product, the same as WooCommerce's own gallery changes. If you leave without updating, nothing changes.

= Can I make a gallery video the product image? =

No. A product image has to be a picture, so videos in the gallery have no star and can't be dropped on Product image.

= Does it change my pictures or files? =

No. It only changes which picture is the product image and which are in the gallery. Files, file names and alt text are never edited.

= Who can use the tools? =

The picture tools: anyone who can edit products (the edit_products capability). Developers can change that with the mmiwc_required_capability filter. Column layouts: anyone who can manage WooCommerce (the manage_woocommerce capability) changes them, for everyone.

= Where do I change a list's columns? =

Open the list (Products, Posts, Pages, Media in list view, or Users) and click Screen Options at the top right. Under WordPress's own column boxes is Column layout for everyone: drag or use the arrows to reorder, type a heading, set a width, untick a column to take it out, and add columns at the bottom. Click Save column layout. Start over brings back the list's own columns.

= Can a custom field show a password or key? =

No. Custom fields whose names suggest a password, token, licence or key are never offered or shown in a list.

= What happens to a column another plugin adds later? =

It shows at the end of the list until you place it.

= Why do bulk edits of many products fail without this? =

WordPress saves every selected product in one request, and every plugin that reacts to a product change runs once per product inside it. On many hosts a request is stopped after 30 to 300 seconds, often in the middle of a product. MMI Tools runs the same change in short steps, so no single request runs long.

= What if the server stops in the middle of a step? =

The step's products that were saved stay saved. The product the server stopped on is listed as not changed, with a note to check it, and the change goes on with the next one. No product is changed twice, so an edit such as "raise prices by 10%" can't be applied twice.

= Can two people run bulk changes at once? =

Yes. Their steps take turns, so the server never runs two at once.

== Screenshots ==

1. Drag a gallery picture onto Product image to make it the main picture.
2. File name, size, dimensions and alt text under the product image.
3. The gallery's List view.
4. Every tool and its switch on WooCommerce → MMI Tools.
5. Choose the Products list's columns in Screen Options: add product fields, take columns out, reorder, rename and size them.

== Changelog ==

= 1.4.2 =
* Tested with WooCommerce 11.4. No change to how the plugin works.

= 1.4.1 =
* Code comments brought up to date. No change to how the plugin works.

= 1.4.0 =
* New: Bulk changes in steps. Bulk edit, Move to Trash, Restore and Delete permanently on more than 20 products now run a few products at a time with a progress bar, Pause, Continue and Stop, instead of in one request that can time out. Products that weren't changed are listed with the reason. Select every product the list matches, across all its pages.

= 1.3.0 =
* New: Column layout. Add, remove, reorder, rename and size the columns of the Products list for everyone, add product fields, taxonomies and custom fields as sortable columns, and let a wide list scroll sideways instead of squeezing. Also on the Posts, Pages, Media and Users lists, from each list's Screen Options.

= 1.2.0 =
* New: WooCommerce → MMI Tools, one page listing every tool by the screen it works on, with a switch for each. The Plugins screen's Settings link opens it.

= 1.1.0 =
* New: drag the product image into the gallery. It lands where you drop it, and Product image is left empty. Undo is one click.

= 1.0.0 =
* New: drag a gallery picture onto Product image, or click its star, to make it the product image. The old product image moves into the gallery. Undo is one click.
* New: file name, dimensions, file size, attachment ID and alt text for the product image and every gallery picture, with a link to the Media Library.
* New: List view for the product gallery.
