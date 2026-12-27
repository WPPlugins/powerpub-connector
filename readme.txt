=== PowerPub – AI Blog Writer & Publisher ===
Contributors: gina3030
Tags: AI writer, Blog automation, Content publishing, SEO, Content management
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.29
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate, optimize, preview, schedule and publish WordPress articles with PowerPub’s AI-powered content publishing platform.

== Description ==

PowerPub is an editorial workspace developed by [SwitchCode](https://switchcode.io). Start with a Word document, a Google Doc, your own writing or an AI-generated first draft. Edit it in [PowerPub](https://powerpub.io), see how it reads on desktop and mobile, and send the reviewed version to the WordPress site you choose.

This plugin is the WordPress connector, not a local AI blog writer. The editor, blog post generator, SEO checks, team review and scheduling run in your PowerPub account. The connector runs on your site: it verifies the connection, accepts authorized article and media changes, and can share theme settings or display eligible ads. Installing it alone does not contact PowerPub, generate a draft, publish a post or start tracking visitors.

= Key Features =

* **Write and review before going live.** Import a supported document or generate an editable first draft. Adjust the title, body, images and excerpt. In a team review workflow, an assigned reviewer can request changes or approve a specific revision without publishing it.
* **Preview your article, not just the text.** With theme sharing enabled, PowerPub uses supported WordPress colors and typography for its reader preview. Compare desktop and mobile layouts; the installed WordPress theme still controls the final page.
* **SEO content optimization.** Check headings and article metadata, then revise the SEO title and description in PowerPub. On WordPress, only supported, registered and writable SEO fields can be updated. A score is editorial guidance, not a ranking guarantee.
* **Article scheduling and updates.** Publish now, send a WordPress draft or, on an eligible paid plan, schedule an approved article for later delivery. Automated WordPress publishing here means an explicitly scheduled send, not publishing every edit. Subsequent updates target the linked post; conflicting outside edits stop the update.
* **Blog monetization.** Preview sponsor placements and use supported positions on linked articles. AdSense management in PowerPub is separate from direct promotional ads. Visitor consent, publisher setup and network eligibility still determine whether a network ad can appear.
* **Multi-site publishing.** On eligible plans, choose between connected publications without sharing WordPress passwords with writers. Each site has its own connection and permissions; plan credits are shared across sites.

= How It Works =

1. [Create a PowerPub account](https://powerpub.io/sign-up) or sign in to your existing account. Install the plugin and approve the exact account and website in both PowerPub and WordPress.
2. Draft or import an article in PowerPub. Review its content, SEO fields, desktop/mobile preview and any ad placements. Saving privately does not change the live article.
3. Choose WordPress draft, Publish, or Schedule where available. PowerPub sends the selected revision; the connector returns the post identity and status so later changes update the same post.

= Who Is PowerPub For? =

Bloggers and content publishers can turn an existing document into a reviewed WordPress post. WordPress freelancers and small marketing agencies can keep client sites separate while working in one editorial workspace. Businesses managing several websites can choose the destination, ask for review and see which version went live.

[Start free](https://powerpub.io/sign-up) · [WordPress setup and publishing guide](https://powerpub.io/how-to-automate-blogs-using-powerpub) · [Current plans](https://powerpub.io/#plans) · [Contact support](https://powerpub.io/contact).

== Installation ==

1. In WordPress, open Plugins > Add New > Upload Plugin, upload powerpub-connector.zip and activate it. Already using PowerPub Connector? Replace that plugin in place. The directory, saved options and article mappings are unchanged; do not delete the old plugin first.
2. Open Settings > PowerPub. Choose Production and review the disclosures. **Enable options & connect** selects theme sharing, existing article/category management and ad delivery. Optional view/impression/click reporting is a separate, unchecked choice.
3. Sign in to PowerPub, approve the matching account and website, then return to WordPress and confirm them. No WordPress password or SSH key is sent. A connection test creates no sample post.
4. Review the detected theme and individual permissions under Advanced settings. If a theme does not expose all the supported values, enter them manually or publish without a theme profile. Upgrading an existing connection does not opt it into additional features.
5. Before enabling advertising for visitors, configure consent and the providers you use. Existing application-password publishing can stay in place alongside the plugin’s theme/ad features; PowerPub will not retry a publication through another connection.

== Frequently Asked Questions ==

= Is an account required, and what is free? =
Yes. The plugin is free to install; the external service requires a PowerPub account. Free includes one connected WordPress site, two one-time lifetime PowerPub credits per account, and a separate allowance of three new live articles per UTC month. An update to an already-published article is not another new publication. One credit generates or regenerates one saved article draft of up to 2,000 words; failed saves and retries of the same request do not spend a second credit. Manual writing, document imports, editing, preview and publication use no AI credits. Free credits do not refill each month.

= What requires a paid plan? =
Article scheduling requires paid access. Starter supports up to two connected sites and ten monthly credits, Studio five sites and twenty monthly credits, and Agency twenty sites and fifty monthly credits. Paid credits are shared across the account and do not roll over. Team and ad-management options depend on the plan. See [current pricing and allowances](https://powerpub.io/#plans). There is no separate plugin subscription.

= What access does the connector have? =
A revocable credential is bound to the approved site and installation. It is not a WordPress login and cannot change users, roles, plugins, themes, code or global settings. Creating or updating managed posts, assigning terms, uploading images and publishing require the corresponding WordPress permissions. If Website article management is authorized, eligible existing posts can be listed and explicitly adopted for updates, moved between categories or sent to Trash. Posts bound to a different PowerPub site are not available. Ordinary Unpublish returns the linked post to Draft; explicit deletion uses WordPress Trash. Uninstall removes the connection but retains articles and media.

= Can PowerPub change permalinks or site-wide verification tags? =
No. PowerPub can check the permalink structure, not change it. To use category/article URLs, a WordPress administrator should review redirects for existing links, then choose Settings > Permalinks > Custom Structure and enter /%category%/%postname%/. The optional site-wide AdSense verification meta tag is managed locally in Settings > PowerPub > Advanced settings. The tag alone does not load ads.

= Which ad placements are automatic? =
With ad delivery authorized, the connector offers eight positions on linked published posts: below title, after introduction, between sections, before conclusion, below hero, above resources, article sidebar and before footer. These are article positions, not site-wide widgets. For example, after introduction follows the first nonempty top-level paragraph. The article sidebar stacks below the text on mobile. Existing slots, shortcodes and blocks take precedence without duplicates. Custom themes that omit normal WordPress content hooks need a compatible theme integration. Advanced rails and masthead placements require actual theme hooks. Neither a preview nor an empty slot proves a paid ad is serving.

= How do I control consent and reporting? =
Turn reporting off in Advanced settings without disabling direct ads. For general ad delivery, use the powerpub_connector_visitor_consent filter; it permits delivery by default and can be connected to your consent manager to withhold it. The separate powerpub_connector_adsense_consent_granted and powerpub_connector_adsterra_consent_granted filters default to false. The connector is not a consent-management platform. You can withdraw local creative consent for the current page; enabling it again requires a fresh page load.

= What happens to revisions, staging and comments? =
PowerPub stops an update if it detects an outside edit. Review the original before retrying; do not delete reservation records to force another post. Native WordPress comments stay with the original. Production and an explicitly authorized HTTPS development workspace use separate credentials; either approved workspace can write to its connected destination, so use staging or disposable articles for tests. A private site or hosting challenge can prevent pairing; the plugin does not bypass those protections.

== Screenshots ==

1. PowerPub article editor: edit a sample draft and its article details before sending anything to WordPress.
2. PowerPub ad placement editor: compare positions in the sample article. This is a placement preview, not a live network ad.
3. PowerPub article desk: see draft and published sample articles for a selected publication. All three screenshots show the external PowerPub workspace with fictional content.

== External Services ==

= PowerPub by SwitchCode — required for the connection =

On explicit setup, WordPress sends the site address/name, installation identifier and short-lived pairing proof to https://powerpub.io/api/wordpress for account and destination approval. After both confirmations, a revocable, site-bound credential authenticates content requests. PowerPub stores its copy encrypted; WordPress stores a hash. Authorized operations exchange selected article HTML, metadata, post IDs, status, preview/permalink URLs, taxonomy/author choices, SEO fields and public image addresses to create, read or update articles. If website-library access is authorized, listings and selected existing article content are returned for import or management. Activation alone sends nothing.

Optional theme sharing sends seven validated typography and color values with the approved site/installation and homepage identity. It reads WordPress theme metadata or trusted site-provided values; it does not upload theme files or execute homepage scripts. Development is optional: a WordPress administrator must approve the exact PowerPub HTTPS development origin separately; the same exchanges then use that origin rather than production.

With ad delivery enabled on eligible linked posts, readers load PowerPub’s ad runtime and request eligible placement data from https://powerpub.io/api/public . Requests include the website, article slug, positions and, for advanced local layouts, selected creative IDs. The service receives normal network data such as IP address. Without a valid eligibility response, local creatives are not shown. Optional reporting adds views, visible impressions and clicks with article, ad, campaign and placement identifiers, acquisition source and a browser visitor identifier. Reporting is off unless selected. Local ad layouts may store dismissal, session frequency limits and a short-lived navigation flag in browser session storage separately from reporting.

[PowerPub Terms](https://powerpub.io/terms) · [PowerPub Privacy Policy](https://powerpub.io/privacy).

= Google AdSense — optional =

Only for an eligible configured article and the site’s separate AdSense consent signal, the connector requests public publisher configuration from PowerPub and permits Google’s official adsbygoogle script from pagead2.googlesyndication.com. The reader’s browser may send Google the public publisher and ad-unit identifiers, page context, IP address and browser/network information for ad delivery and measurement. Google may use cookies or identifiers under its policies and the site’s consent choices. Neither publishing nor direct sponsor placements require Google. A verification meta tag alone makes no Google request. [AdSense Terms](https://adsense.google.com/adsense/terms) · [Google Privacy Policy](https://policies.google.com/privacy).

= Adsterra — optional =

Only when an eligible article banner is configured and the separate Adsterra consent signal permits it, the browser requests a zone-specific banner in an isolated frame. Adsterra receives the configured zone key and size plus network data such as IP address, browser details and referrer subject to browser policy. It may use identifiers to deliver or measure ads. No WordPress credentials are included. [Adsterra Publisher Terms](https://adsterra.com/publishers-terms-managed/) · [Adsterra Privacy Policy](https://adsterra.com/privacy-policy-managed/).

= Publisher-selected image/video hosts and sponsor links — optional =

To import an image, WordPress requests the selected public HTTPS URL from its source host. To display a configured creative, a reader’s browser may request its image or video from the selected host. Clicking a sponsor link visits its destination. Those hosts receive the requested URL and ordinary network request data; PowerPub does not send them the WordPress credential. There is no fixed provider or single applicable terms/privacy URL for publisher-selected hosts. Consult the policies for the hosts and links you choose.

== Changelog ==

= 1.0.29 =
* Removed the website-library postmeta anti-join. Read posts in bounded batches, preserve ownership and edit-permission checks, and paginate visible articles without skipping later results.

= 1.0.28 =
* Added paginated website taxonomy synchronization, permission-checked category/tag creation and verified multi-category assignment.

= 1.0.27 =
* Renamed the existing plugin to PowerPub – AI Blog Writer & Publisher and identified SwitchCode as its developer. No new plugin, connection, content permission or migration is required.
* Updated the directory listing, plan disclosures, setup guidance, screenshots and third-party service descriptions. Existing publishing permissions and local-only site settings are unchanged.

= 1.0.26 =
* Removed remote changes to permalinks and global verification tags. Verification tags can be managed locally in WordPress.
* Removed administrator impersonation. Scoped content operations check the approving user's current permissions without logging in as that user.
* Restricted library fields, SEO keys and executable markup. Clarified publishing permissions and third-party service disclosures.

= 1.0.25 =
* Added local styles for article intake templates, responsive comparison tables and active-section highlighting for guide contents. Guide anchor links also work without JavaScript.

= 1.0.24 =
* Magazine articles now include heading links, current-section highlighting, mobile-collapsible contents and reading progress. Reading controls run locally without tracking.

= 1.0.23 =
* Added authenticated permalink checks and an explicit administrator-approved site-wide category/post-name URL setting. Existing URLs may change; review redirects before enabling.

= 1.0.22 =
* Add explicit-update local ad layouts with stable article block anchors and separate format, provider and device settings.
* Add local video, recommendations and dismissible overlays with session limits, safe-area checks and one-overlay arbitration.
* Require real template hooks for rails and mastheads; do not fabricate theme support.
* Keep Google and Adsterra on their existing integrations; unsupported network formats stay unavailable.
* Check local creative eligibility without tracking before rendering, including cached pages.

= 1.0.21 =
* Match article placements inside supported layout wrappers without splitting headings, tables, code or images.
* Register the consent-authorized article-specific Google loader through WordPress script APIs.
* Export public Connector version/placement evidence for live diagnostics.
* Keep initialized network ads intact during direct-ad polling; configuration changes need a fresh page load.

= 1.0.20 =
* Separate optional reporting from one-button connection setup; leave it unchecked by default.
* Capture reporting consent in the initiating administrator's expiring server-side pairing record.
* Preserve existing reporting choices on upgrades, feature activation and connection-completion retries.
* Clarify existing-post adoption, update, category and Trash permissions and all eight automatic article placements.
* Retain public service policy links and administrator/account confirmation.

= 1.0.19 =
* Automatically render all eight enabled positions on linked published articles.
* Add featured-image and inline-image hero anchors, a Resources anchor, a responsive article-side rail and an article-end footer position.
* Preserve explicit slots and opt-outs, prevent duplicate positions, and exclude secondary-loop posts.
* Upgrade the plugin, retain existing settings, and run Test connection in PowerPub to refresh saved capabilities. No article republish is required for runtime-rendered positions.

= 1.0.18 =
* Connect theme and ad features alongside existing application-password publishing, without replacing credentials or article IDs.
* Native REST publications can include an authenticated, rendering-only post binding. It does not adopt posts into plugin content management.
* No automatic publishing fallback. Revoking the Connector disables its renderer without revoking the site's application password.

= 1.0.17 =
* Default administrator setup selects all plugin options with one connection button and automatic validated WordPress theme detection.
* Existing connections can enable all options without replacing credentials or article mappings. Advanced settings retain individual controls.
* Preserve account approval, environment isolation, provider consent and no-network/no-permission-change activation.

= 1.0.16 =
* Add authenticated WordPress read-back and tags for PowerPub's Google Docs workflow.

= 1.0.15 =
* Explicit PowerPub Unpublish requests move the original managed post to WordPress Trash, with identity verification, conflict checks and delete permission checks. Legacy draft-only requests remain compatible.

= 1.0.14 =
* Authorized website article management can move posts between existing categories without changing their content, slug or visibility.

= 1.0.13 =
* Clear only the failed local connection request when registration fails.
* Show the selected service address and HTTP status on failed approval refresh.
* Preserve production/development credentials, permissions and final administrator confirmation.

= 1.0.12 =
* Keep production connections intact while separately authorizing an exact development environment.
* Add independent environment credentials, permissions, pending approvals and revocation.
* Production stays the default. Development is optional, administrator-approved and HTTPS-only.

= 1.0.10 =
* Add a WordPress settings checklist for connection, theme review, sharing authorization and PowerPub profile refresh.
* Explain how to continue after incomplete detection without enabling ads or executing external scripts.

= 1.0.9 =
* Detect homepage typography and colors from WordPress global theme settings and generated CSS.
* Keep detection separate from consent; review and explicit administrator approval are required before export.
* Do not execute homepage JavaScript, fetch external stylesheets or guess missing values.

= 1.0.8 =
* Establish the original article conflict baseline after explicit version-checked adoption, preserving native content and URLs.
* Reject library trash operations for posts bound to another PowerPub website.
* Retain native Unicode slugs when updating the original. Outside edits still require review.

= 1.0.5 =
* Separately administrator-approved global AdSense verification meta-tag management. PowerPub owners review the exact destination and publisher before each change. Does not edit themes, load Google scripts or republish articles.

= 1.0.4 =
* Restore native comments for managed published articles and render them once before classic or block-theme footers. Preserve saved discussion and moderation.

= 1.0.3 =
* Authenticated managed-post read-back confirms post identity, status, permalink and WordPress login preview without creating or publishing content.

= 1.0.2 =
* Optional administrator-owned theme-token export for runtime-only homepages, bound to the existing authenticated website connection.

= 1.0.1 =
* Close comments and pingbacks for managed articles and hide native classic/block comment sections without deleting discussion data.

= 1.0.0 =
* Initial restricted HTTPS connection and managed publishing protocol.
* Explicit administrator/account confirmation, revocation, media/alt validation and conservative retry protection.
* Optional theme-aware ad blocks, shortcodes and hook integration with separate analytics opt-in.

== Upgrade Notice ==

= 1.0.10 =
After updating, open Settings > PowerPub and follow the Next steps checklist to review theme detection and confirm the saved profile in PowerPub.

= 1.0.11 =
This release uses PowerPub's primary production website, https://powerpub.io, for connection setup and ad delivery.

= 1.0.0 =
Initial release. Review service disclosures and complete isolated testing before installing on a production website. WordPress.org submission is a separate manual owner action.
