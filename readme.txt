=== MMI Tools for WooCommerce ===
Contributors: musicmannstudios
Tags: woocommerce, product images, product gallery, featured image, media library
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Drag pictures between Product image and the gallery, see each picture's details, and choose the columns of the Products list.

== Description ==

The product edit screen shows your product pictures as small squares with no names. Changing the main picture means opening the media window and finding the same picture again. Finding a product's picture in the Media Library means guessing its file name.

MMI Tools for WooCommerce fixes both, inside WooCommerce's own Product image and Product gallery boxes. It also lets you choose what the Products list shows, so the columns you need fit on one screen.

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

= Light and private =

* Loads only on the product edit screen and the lists whose columns you manage.
* Adds no database tables. The column layouts are one setting, and a list with no layout is drawn exactly as before.
* Never contacts any outside service, and collects no data.
* Works with WooCommerce's classic product editor, the only product editor in WooCommerce 11.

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

When you click **Update** (or **Publish**) on the product, the same as WooCommerce's own gallery changes. If you leave without updating, nothing changes.

= Can I make a gallery video the product image? =

No. A product image has to be a picture, so videos in the gallery have no star and can't be dropped on Product image.

= Does it change my pictures or files? =

No. It only changes which picture is the product image and which are in the gallery. Files, file names and alt text are never edited.

= Who can use the tools? =

The picture tools: anyone who can edit products (the `edit_products` capability). Developers can change that with the `mmiwc_required_capability` filter.

Column layouts: anyone who can manage WooCommerce (the `manage_woocommerce` capability) changes them, for everyone.

= Where do I change a list's columns? =

Open the list (Products, Posts, Pages, Media in list view, or Users) and click **Screen Options** at the top right. Under WordPress's own column boxes is **Column layout for everyone**: drag or use the arrows to reorder, type a heading, set a width, untick a column to take it out, and add columns at the bottom. Click **Save column layout**. **Start over** brings back the list's own columns.

= Can a custom field show a password or key? =

No. Custom fields whose names suggest a password, token, licence or key are never offered or shown in a list.

= What happens to a column another plugin adds later? =

It shows at the end of the list until you place it.

== Screenshots ==

1. Drag a gallery picture onto Product image to make it the main picture.
2. File name, size, dimensions and alt text under the product image.
3. The gallery's List view.
4. Every tool and its switch on WooCommerce → MMI Tools.
5. Choose the Products list's columns in Screen Options: add product fields, take columns out, reorder, rename and size them.

== Changelog ==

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
