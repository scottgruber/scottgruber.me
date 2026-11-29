---
title: "Orbits and pixels: how Newton’s Principia became a design system"
date: 2026-03-27
draft: true
summary: The winemaker behind Scholium studies Proposition 1 of Newton’s Principia. Its off-center attractor, its limit argument and its equal areas became the grid, the type scale and the spacing of scholiumwines.com.
postTags: ["Design", "Web craft"]
---

The winery is called Scholium. The word comes from the Latin for a marginal note: the annotations ancient and medieval scholars wrote in the margins of texts, footnotes to the tradition. Newton’s *Principia Mathematica* is dense with scholia. It felt like the right name.

I first read about the winemaker’s relationship with Proposition 1 of Newton’s *Principia* in his own words. He described spending a year studying it with a teenager on the Vallejo–San Francisco ferry, drawing diagrams on tables, their final exam a public proof before the boy’s parents on an easel in the kitchen. The proposition, he wrote, has “a surface simplicity yet it is impossible for me to master it.” And winemaking, for him, has the same quality: “there is something luminous and knowable going on, even if it is impossible to master it.”

When I sat down to design the website for Scholium Wines, I kept returning to that description. Could a CSS design system actually be *derived* from Proposition 1?

It turns out: yes.

## What the proposition says

Proposition 1 of the *Principia* proves Kepler’s second law: a body under the influence of a central force sweeps equal areas in equal times.

Newton’s proof works by imagining the smooth orbit as the limit of a polygon with ever more, ever shorter sides. At each vertex, the central force (at point S) gives the body an instantaneous impulse. In between impulses, the body travels in a straight line. As the number of sides grows toward infinity, as the interval between impulses shrinks toward zero, the polygon converges to a smooth curve, and the equal-area property holds at every infinitesimal moment.

Three mathematical ideas live in that proof:

1. **An off-center attractor (S).** The orbit is not symmetric. S is not at the center of the ellipse but at a focus. Everything is pulled asymmetrically toward S.
2. **n → ∞.** The limit argument. The polygon becomes a curve not by magic but by taking more and more, finer and finer steps until the discrete becomes continuous.
3. **Equal areas.** The five triangles SAB, SBC, SCD, SDE and SEF in Newton’s diagram have different shapes, different proportions, but identical areas. The *product* is preserved even as the individual factors change.

## Three CSS decisions

### 1. The asymmetric grid (S is off-center)

The label image, the photograph of the place, the face of the wine, is S. It is the fixed attractor that everything else orbits. The winemaker’s prose, the tasting notes, the story: these are the planet in motion.

On a wide screen, the page grid is:

```text
| 0.38fr | 1.62fr | 1fr | 0.38fr |
   gap     prose   side   gap
```

The margins are `1/φ²` ≈ 0.382. They encode the off-center displacement of S. The content column at φ (1.618) and the sidebar at 1 give the ratio of an orbital body to its attractor.

On the home and about pages, the grid simplifies further:

```text
| 1fr (S, the label) | 1.618fr (the orbit, the story) |
```

The label image is `position: sticky`, so as you scroll through the prose, the image remains in place: the center of force, unmoved, as the narrative moves around it. Newton’s diagram, running on a phone.

### 2. Fluid typography (n → ∞)

Before this redesign, the type scale snapped from one set of font sizes below 768px to another above it. A discrete step, like the six-sided polygon in Newton’s diagram with its six visible vertices, each one a jolt.

Newton’s insight was to take the limit: imagine not six steps but a thousand, then infinitely many. The discrete becomes continuous. The polygon becomes a curve.

CSS `clamp()` is that limit argument. Instead of:

```css
/* 767px */  font-size: 1.5rem;
/* 768px */  font-size: 2rem;   /* ← visible jolt */
```

Every font size token is now:

```css
--font-size-display: clamp(1.802rem, 1.584rem + 1.091vw, 2.566rem);
```

The formula is direct: choose a minimum (small screens) and a maximum (large screens), compute the slope and intercept over the viewport range 320px → 1440px, and let `clamp()` do the interpolation. The type scale doesn’t jump; it *orbits*. Every pixel of viewport width is an infinitesimal step, and the orbit is smooth.

This applies to the full type scale (fourteen sizes, from `x-small` to `xxxx-display`) and to all the structural spacing tokens. There are no more breakpoint overrides for typography or spacing. Only one `@media` query remains: the grid activates at 768px, the moment the screen is wide enough to hold the two-column layout.

### 3. The √φ spacing progression (equal areas)

Newton’s triangles have equal areas even though they have very different shapes. What is preserved is the *product*, not any individual dimension.

The golden ratio φ ≈ 1.618 appears throughout classical geometric constructions, the ones Newton used. Its square root, √φ ≈ 1.272, is the geometric mean between 1 and φ. A sequence growing by √φ at each step has the property that every two consecutive steps multiply by exactly φ, and every four steps multiply by φ².

The structural spacing scale:

| Token | Max value | φ relationship |
|-------|-----------|----------------|
| `--spacing-large` | 1.618rem | = φ exactly |
| `--spacing-x-large` | 2.059rem | = φ × √φ |
| `--spacing-xx-large` | 2.618rem | = φ² exactly |

These are not arbitrary. At the maximum viewport width (1440px), the three largest spacing tokens converge to exact powers of φ. The “area,” the product of the ratio, is preserved at each interval, just as Newton’s triangles have equal area despite their changing shapes.

## What it actually looks like

A reader loading the site on a phone sees the label image first, then the prose below it. The type is readable at 1.802rem for headings and 1rem for body text.

Rotate to landscape. Resize the window. Widen it to a tablet. The type grows *continuously*: no snap, no jump. There is no moment where the page feels like it has switched between layouts.

On a wide screen, the label image is in a narrow left column, sticky. As you read, Newton’s S stays fixed. The text orbits it. The wider the screen, the wider the content column, the further the prose extends into the page, but always held in relation to that fixed image, in a ratio of 1 : φ.

You will probably not notice any of this while reading about a wine. That is the point.

## On mastery

The winemaker wrote that Proposition 1 remains “not only marvelous but nearly opaque” no matter how many times he returns to it. That he can follow Newton, but cannot master him.

A design system that comes out of this diagram doesn’t need to be fully understood to be used. The grid proportions look good without knowing they are `1/φ²` and `φ`. The fluid type scale feels comfortable without knowing it is Newton’s limit argument. The spacing feels harmonious without knowing the equal-area geometry underneath.

That is what the winemaker meant, I think, about the proposition and the wine: “there is something luminous and knowable going on.” You can taste it. You don’t have to master it.
