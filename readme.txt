=== TLDers Core ===
Contributors: tlders
Tags: domains, hosting, affiliate, tools, framework
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The shared framework behind every TLDers plugin: one admin menu, settings, safe HTTP with caching, rate limiting and a deals engine.

== Description ==

TLDers Core is required by the TLDers plugins (WHOIS lookup, DNS tools, hosting directory, deals, comparison tables and more). On its own it adds a **TLDers** menu that lists the TLDers plugins you have active.

It provides:

* One **TLDers** admin menu and settings pages for every TLDers plugin.
* Safe, cached HTTP requests and per-visitor rate limiting for public tools.
* The shared deals engine used by Domain, Hosting and Software Deals.
* A **Free vs Pro** page. Every TLDers plugin is complete and free; the optional TLDers Pro add-on adds automation, reports and integrations. Pro prompts appear only on TLDers screens and can be dismissed.

= Your data =

Deleting a TLDers plugin keeps its data by default, so reinstalling brings everything back. To remove a plugin's data for good, tick **Delete a TLDers plugin's data when the plugin is deleted** on the TLDers dashboard first.

= External services =

TLDers Core itself contacts no external service. The "Upgrade to Pro" links open tlders.com in your browser only when you click them.

== Changelog ==

= 0.4.0 =
* Module::kses() filters the HTML that tools return, with an allow-list that keeps form and ARIA attributes.
* Escape admin output where it is printed.

= 0.3.2 =
* Tested with WordPress 7.1. Code fixes found by Plugin Check.

= 0.3.1 =
* Fix: Pro feature labels are read on first use, so plugins no longer load translations before init (WordPress 6.7+ notice).

= 0.3.0 =
* New: Free vs Pro page, Pro badges and one dismissible upgrade notice on TLDers screens.
* New: shared feature gate for TLDers Pro (`TLDers\Core\Features::can_use()`, `tlders_is_pro_active()`).
* New: "Delete data on uninstall" choice on the dashboard (off by default).

= 0.2.0 =
* Deals engine, typed fields, formatting helpers and tracked-link sync.
