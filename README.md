# Entity Schema for WordPress (Person + sameAs)

When someone searches your name, Google and AI assistants try to work out **which person (or organization) your site is about** and which profiles elsewhere belong to the same entity. This plugin states it for them, in structured data they read directly.

- **A `Person` or `Organization` node** with name, job title, description, photo, employer, university, topics and every profile URL in `sameAs`.
- **`WebSite` and `ProfilePage` nodes** on your homepage and About page, both pointing at that entity.
- **Merges into Rank Math and Yoast** instead of duplicating them: it adds your `sameAs` profiles and missing details to the node your SEO plugin already prints.
- **`rel="me"` links** in the homepage `<head>`, plus an `[entity_profiles]` shortcode for visible profile links, used by Gravatar, Mastodon and other profile checks.

Extracted from the code behind [devanshkaushal.com](https://github.com/devanshkaushal/devanshkaushal.com).

## What it outputs

```json
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "Person",
      "@id": "https://example.com/#person",
      "name": "Asha Verma",
      "url": "https://example.com/",
      "jobTitle": "Founder, Example Labs",
      "worksFor": { "@type": "Organization", "name": "Example Labs", "url": "https://example.org" },
      "alumniOf": { "@type": "CollegeOrUniversity", "name": "Example University" },
      "knowsAbout": ["SEO", "IoT"],
      "sameAs": [
        "https://www.linkedin.com/in/example",
        "https://github.com/example"
      ]
    },
    {
      "@type": "WebSite",
      "@id": "https://example.com/#website",
      "url": "https://example.com/",
      "name": "Asha Verma",
      "publisher": { "@id": "https://example.com/#person" }
    }
  ]
}
```

## Install

1. Download this repository as a ZIP (**Code → Download ZIP**).
2. **Plugins → Add New → Upload Plugin**, choose the ZIP, **Activate**.
3. **Settings → Entity schema**: fill in your details and paste your profile URLs, one per line.
4. Test your homepage with Google's [Rich Results Test](https://search.google.com/test/rich-results) or the [Schema Markup Validator](https://validator.schema.org/).

To show your profiles on the site, add `[entity_profiles]` to a footer widget or your About page.

## How it behaves with SEO plugins

| Active plugin | What this plugin does |
|---|---|
| None | Prints its own JSON-LD on the homepage, About page and blog posts |
| Rank Math | Adds `sameAs` and missing details to Rank Math's Person/Organization; adds the node on entity pages if Rank Math has none |
| Yoast SEO | Same, through Yoast's schema graph |
| AIOSEO, SEOPress | Prints its node on the homepage and About page only. Check the output for duplicates and turn off the other plugin's Person schema if needed |

## Tips that matter more than the code

- **Only list profiles that link back to your site.** Two-way links are what confirm they're the same person.
- **Use exactly the same name, photo and one-line description** on the site and every profile.
- `sameAs` helps search engines connect the dots; it doesn't guarantee a knowledge panel.

## For developers

| Filter | Use |
|---|---|
| `esw_node` | Edit the Person/Organization node before output |
| `esw_profile_label` | Change a profile's link text in `[entity_profiles]`: `( string $label, string $url )` |

## License

GPL-2.0-or-later.

---

Made by **[Devansh Kaushal](https://devanshkaushal.com)**, search and audience strategist.
