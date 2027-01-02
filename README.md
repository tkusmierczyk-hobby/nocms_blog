# NoCMS blog

*NoCMS blog* is a web-content previewing tool (aka on-line log). It displays a list of files and folders stored in [entries](entries) directory -- no DB is used and no separate management tools (besides one provided by your website host) are provided. To add a new entry simply create a new [HTML](https://en.wikipedia.org/wiki/HTML) or [MD](https://en.wikipedia.org/wiki/Markdown) file directly in the directory or in a sub-folder. Labels (tags) and date information are parsed from files/folders names. For example test it [here](https://students.mimuw.edu.pl/~tk290810/blog_template/), [here](https://students.mimuw.edu.pl/~tk290810/memes/) or [here](https://students.mimuw.edu.pl/~tk290810/blog/?alllabels=1&labels=ML).

## Features

 *  [HTML](https://en.wikipedia.org/wiki/HTML) and [MD](https://en.wikipedia.org/wiki/Markdown) support (fully-custom entries e.g. using php, can be used as well)
 * Label-based filtering (tags) 
 * Paging
 * Short abstract (`abstract.html`) and content illustration (`icon.png`) can be used for folder-stored entries; without `abstract.html`, the abstract is taken from the first paragraph of the MD file (see `$ABSTRACT_WORDS` in [config.php](config.php))
 * [CSS](https://en.wikipedia.org/wiki/CSS)-controlled look and feel
 * Configurable formatting and sorting
 
## Requirements

 * PHP must be available on the server used to host *NoCMS blog*. 
 * [show.php](show.php) uses [Parsedown](https://github.com/erusev/parsedown) to display MD files.

## Configuration

Look and feel is chosen in [style.css](style.css), which imports one of [style_modern.css](style_modern.css), [style_classic.css](style_classic.css) or [style_symbols.css](style_symbols.css) (uncomment one, comment out the others); the imported file can be edited to adjust the look further (and respective HTML templates if needed). Most of behavior can be adjusted by editing `Configuration` section of [index.php](index.php): The main logic works by parsing list of files and folders from which it creates a list of records `field_name => field_value`, e.g. url, path, timestamp etc. Then, the records are sorted, filtered by labels and used to format entries following `ENTRY_FORMAT`.  


## Files

 * [entries/](entries) - source directory where the entries are stored (see [samples](entries))
 * [index.php](index.php) - the main file enumerating entries
 * [config.php](config.php) - configuration of filtering, parsing and rendering
 * [style.css](style.css) - selects one of the three stylesheets below
 * [style_modern.css](style_modern.css) - CSS feel-and-look specification
 * [style_classic.css](style_classic.css) - CSS feel-and-look specification (the original look)
 * [style_symbols.css](style_symbols.css) - variation of [style_modern.css](style_modern.css) with symbols instead of text and everything slightly larger
 * [actions.js](actions.js) - JavaScript code used to unfold ranges of pages and to return from an entry to the same page of the list
 * [show.php](show.php) - displays entries (invoked from `ENTRY_FORMAT` in [index.php](index.php) -- optional)
 * [template_entry_index.html](template_entry_index.html) - HTML template used to render content stored in folders
 * [template_entry_standalone.html](template_entry_standalone.html) - HTML template used to render standalone content
 * [gallery_entry_index.php](gallery_entry_index.php) - optional JPEG gallery: copy it as `index.php` into a folder with images, directly in [entries/](entries) (requires PHP >= 7.4 with `gd`; `exif` is used to rotate photos and `posix` to cache thumbnails)
 * [logo.png](logo.png) - default logo
