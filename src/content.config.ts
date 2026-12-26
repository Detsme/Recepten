import { defineCollection } from 'astro:content';
import { glob } from 'astro/loaders';
import { z } from 'astro/zod';

export const categorieen = [
  'Voorgerecht',
  'Hoofdgerecht',
  'Bijgerecht',
  'Nagerecht',
  'Gebak',
  'Overig',
] as const;

// Labels the site uses to combine courses automatically (see src/lib/combineren.ts).
export const keukens = [
  'Hollands',
  'Frans',
  'Italiaans',
  'Duits',
  'Spaans',
  'Amerikaans',
  'Aziatisch',
  'Overig',
] as const;
export const zwaartes = ['Licht', 'Gemiddeld', 'Stevig'] as const;
export const seizoenen = ['Lente', 'Zomer', 'Herfst', 'Winter'] as const;
// Why you wait: shown after the waiting time, e.g. "+ 4 uur marineren".
export const wachtredenen = ['in de oven', 'stoven', 'sudderen', 'marineren', 'rijzen', 'rusten', 'afkoelen', 'opstijven', 'invriezen', 'weken', 'trekken'] as const;

const recepten = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/recepten' }),
  schema: z.object({
    titel: z.string(),
    categorie: z.enum(categorieen),
    personen: z.number().int().positive().optional(),
    oven: z.string().optional(),
    kcal: z.number().optional(),
    // Time in minutes: actively busy, and waiting (oven, marinating, setting...) with the reasons.
    tijd_bereiden: z.number().int().nonnegative().optional(),
    tijd_wachten: z.number().int().nonnegative().optional(),
    wachten: z.array(z.enum(wachtredenen)).default([]),
    foto: z.string().optional(),
    // Only for example photos by others: shown as a credit line under the photo.
    foto_maker: z.string().optional(),
    foto_licentie: z.string().optional(),
    foto_bron: z.string().url().optional(),
    // Where the recipe comes from (book, website, person) and who sent it in.
    bron: z.string().optional(),
    ingestuurd_door: z.string().optional(),
    tip_steven: z.string().optional(),
    // Numbers of the scans in the beheer panel that this recipe was made from.
    scan: z.array(z.number().int().positive()).default([]),
    ingredienten: z.array(z.string()).default([]),
    benodigdheden: z.array(z.string()).default([]),
    bereiding: z.array(z.string()).default([]),
    // Combining courses: manual pairings first, labels for automatic suggestions.
    past_bij: z.array(z.string()).default([]),
    keuken: z.enum(keukens).optional(),
    zwaarte: z.enum(zwaartes).optional(),
    seizoen: z.array(z.enum(seizoenen)).default([]),
  }),
});

// A variation on a recipe: extra ingredients, ingredients to leave out, extra steps.
// One file per variation, so a reader's variation can be added without touching the recipe.
const varianten = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/varianten' }),
  schema: z.object({
    // Name or file name of the recipe, as with techniques.
    recept: z.string(),
    naam: z.string(),
    erbij: z.array(z.string()).default([]),
    // Words: every ingredient line containing one of them is left out.
    weglaten: z.array(z.string()).default([]),
    stappen: z.array(z.string()).default([]),
    ingestuurd_door: z.string().optional(),
  }),
});

const technieken = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/technieken' }),
  schema: z.object({
    titel: z.string(),
    samenvatting: z.string().optional(),
    foto: z.string().optional(),
    benodigdheden: z.array(z.string()).default([]),
    stappen: z.array(z.string()).default([]),
    // Names (or file names) of recipes that use this technique.
    recepten: z.array(z.string()).default([]),
  }),
});

export const collections = { recepten, varianten, technieken };
