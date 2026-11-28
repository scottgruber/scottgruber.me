---
title: "Building drjenniferfan.com: art direction meets editorial ease"
date: 2026-03-22
draft: true
summary: How Andy Clarke’s art-directed design, a Craft CMS content builder and an AI coding assistant came together in a site that scores 100 on Lighthouse and still feels easy to edit.
postTags: ["Web craft", "Design", "AI and design"]
---

When Dr. Jennifer Fan needed a website that reflected the thoughtfulness of her practice, the project brought together a designer known for art-directed web design, a developer focused on editorial experience, and an AI coding assistant that helped bridge the two. The result is a site that scores 100/100/100/100 on Lighthouse, loads in under a second, and, most importantly, gives a non-technical editor everything they need to manage content without ever touching HTML.

Here’s the story of how we built it.

## The design: hats off to Andy Clarke

First, credit where it’s due. The visual design and front-end prototype came from **Andy Clarke of [Stuff and Nonsense](https://stuffandnonsense.co.uk)**. Andy is one of the web’s original advocates for art-directed design: the idea that every page on a site can have its own personality, its own layout, its own rhythm, the way a magazine editorial spread would.

Andy delivered a prototype built with **CodeKit, CSS, and HTML**. No Sass. No PostCSS. No webpack. Just clean, modern CSS that takes full advantage of what browsers can do today: fluid typography with `clamp()`, CSS grid layouts, custom properties, and a design system driven by `data-*` attributes. The CSS is expressive and readable, proof that the platform has caught up with the craft.

The prototype included a sophisticated layout system where each page section can take on a different grid personality. Andy named them with his characteristic wit: you’ll find layout names inspired by Hanna-Barbera characters living quietly inside the markup. It’s a detail that makes you smile when you’re deep in the code at midnight.

The color palette uses Display-P3 wide-gamut colors for screens that support them, the typography runs on a single variable font file with full weight and width axes, and every spacing value is fluid. It’s a design that breathes at every viewport width.

Andy’s work set a high bar. Our job was to bring it into a content management system without losing any of that care.

## The CMS: Craft gets out of the way

We chose **Craft CMS 5** for this project, and it turned out to be the right call. The challenge with any art-directed site is that the layouts are opinionated: they depend on content being structured in specific ways. Most CMS platforms fight this. They either give editors too much freedom (and layouts break) or too little (and editors feel trapped).

Craft threads the needle. Here’s how.

**Matrix fields as a content builder.** The main content area on each page is a Matrix field, a flexible, ordered list of content blocks. Editors can add a text block, a pull quote, an image with a caption, a call to action, or a file download. Each block type has exactly the fields it needs, nothing more. An editor doesn’t choose CSS classes or worry about column widths. They write their content, pick a block type, and the template handles the rest.

**Entry types that match the design.** Every page type in the design (standard pages, philosophy entries, service entries, testimonials) has a corresponding entry type in Craft with a field layout tailored to it. The fields an editor sees are the fields that matter for that content. There’s no guessing.

**Global sets for site-wide content.** The footer, the site tagline, the global call to action: these live in Craft’s global sets, editable from one place, reflected everywhere. An editor can update the copyright text or swap the call to action without opening a template.

**Controlled choices, not open-ended fields.** Where the design calls for options (text size, quote variant, image width), those are dropdown fields with curated values. An editor picks “Large” or “Medium,” and the template translates that into the right data attribute. The design stays intact.

The result is a control panel that feels natural to use. An editor logs in, sees their pages, clicks into one, and finds a clean layout of fields organized into tabs: Content, Layout, SEO. They write, they save, they preview. The art direction holds.

## The build: Claude Code and a human eye

This is where the workflow got interesting. We used **Claude Code**, Anthropic’s AI coding assistant, as a development partner throughout the build. Not as a replacement for judgment, but as a collaborator that could move fast on implementation while the human focused on the bigger picture.

Claude Code helped translate Andy’s HTML and CSS prototype into Craft CMS templates, set up the field architecture, configure sections and entry types, and wire up the Twig templates that map Craft’s content to Andy’s markup. It was especially useful for the repetitive but precise work of building out a dozen block templates, each needing to output the right data attributes, handle optional fields gracefully, and degrade cleanly when content is missing.

But here’s what mattered: **the human checked every editorial decision**. How should the content builder feel to an editor who doesn’t know what a Matrix field is? What should the field labels say? Which fields should be required and which optional? Should the standfirst alignment be a dropdown or a button group? These are UX questions that shape whether a CMS is a joy to use or a chore, and they needed a human eye: someone who’s sat with editors and watched them work.

The rhythm was: Claude Code builds, the human reviews the editorial experience, we iterate together. It moved faster than a solo build without sacrificing the care that content management demands.

## The performance: 100 across the board

We’re proud of this one. The production site achieves a **perfect Lighthouse score: 100 for Performance, 100 for Accessibility, 100 for Best Practices, 100 for SEO**.

A few choices got us there:

- **Zero JavaScript.** The site doesn’t need it. No hamburger menus, no carousels, no tracking scripts. CSS handles the interactions.
- **Inlined CSS.** The entire stylesheet is small enough to embed directly in the HTML. That eliminates a render-blocking request and means the browser can start painting immediately.
- **Three network requests.** The page loads with just the HTML document, a background SVG, and a single variable font file. That’s it.
- **Long cache headers.** Fonts cache for a year. Images and PDFs cache for a month. Returning visitors get near-instant loads.

The total page weight comes in around 118 KiB. First paint happens in half a second. There’s zero layout shift and zero blocking time. The server responds in 2 milliseconds.

These numbers aren’t the product of heroic optimization. They’re the natural outcome of restraint: of choosing not to add what doesn’t need to be there.

## Accessibility as a baseline

A perfect accessibility score isn’t a trophy; it’s a starting point. The site includes:

- A skip-to-content link for keyboard users
- Semantic HTML throughout: `<main>`, `<nav>`, `<header>`, `<footer>`
- Proper heading hierarchy on every page
- Color contrast that meets WCAG standards
- Reduced motion support for users who prefer it
- Keyboard navigation that works end to end

These aren’t extras. They’re how the web is supposed to work.

## The stack

For those who like to know what’s under the hood:

- **Design and prototype:** Andy Clarke, Stuff and Nonsense (HTML, CSS, CodeKit)
- **CMS:** Craft CMS 5 (Solo)
- **Templating:** Twig
- **CSS build:** Lightning CSS for minification
- **Fonts:** a single variable WOFF2 file
- **Server:** nginx on Ubuntu, PHP 8.5
- **Local development:** DDEV
- **AI assist:** Claude Code by Anthropic

No JavaScript frameworks. No CSS preprocessors. No build tool chains beyond a single minification step.

## What we learned

Art-directed design and editor-friendly CMS work aren’t at odds; they just require translating one world into the other with care. Andy’s prototype gave us a design system that was already well structured. Craft CMS gave us the content modeling tools to mirror that structure. Claude Code gave us velocity without sacrificing attention to detail. And the human in the loop made sure the people who’ll actually use this site every day, the editors and content managers, would find it intuitive.

The site is fast because it’s simple. It’s accessible because we didn’t skip the basics. And it’s maintainable because the content model matches the design intent.

That’s a good foundation.

*Designed by [Andy Clarke, Stuff and Nonsense](https://stuffandnonsense.co.uk). Powered by [Craft CMS](https://craftcms.com). Assisted by [Claude Code](https://claude.ai).*
