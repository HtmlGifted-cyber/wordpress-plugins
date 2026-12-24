=== Update Watch ===
Contributors: htmlgifted-cyber
Tags: updates, health check, debugging, maintenance, site health
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Observe WordPress component changes and local health indicators before and after updates. No automatic update, rollback or repair.

== Description ==
Update Watch tracks core, PHP, regular plugin and theme versions and activation state, with local lightweight health snapshots and bounded history. The standard update hooks, active-list and theme changes, daily checks and a manual comparison capture observations. Best-effort PHP fatal signals preserve only timestamp, coarse area and type.

== Installation ==
Upload Update-Watch-1.0.0.zip from Plugins > Add New > Upload Plugin, activate, and open Tools > Update Watch. The initial baseline is captured at activation. Click Run health check and compare versions. Optionally request a status-only public homepage probe using the fixed configured homepage and WordPress safe HTTP API, without following redirects.

== Limitations ==
Observed changes are investigation leads, not proof of cause. This plugin does not modify components or automatically repair issues. Core changes are observed on fresh checks; upgrade hooks and fatal shutdown signals can be missed when WordPress or this plugin cannot load. WP-Cron may be delayed. The optional homepage request does not establish correct rendering, login, forms, checkout, payments, or full site functionality. The bounded inventory excludes MU plugins/drop-ins and does not inspect same-version file changes. No external telemetry, error contents, customer information, arbitrary URL probes or public reporting.

== Changelog ==
= 1.0.0 =
Initial release by Jeremy A. Henry / HtmlGifted-cyber.
