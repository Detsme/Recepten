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

const recepten = defineCollection({
  loader: glob({ pattern: '**/*.md', base: './src/content/recepten' }),
  schema: z.object({
    titel: z.string(),
    categorie: z.enum(categorieen),
    personen: z.number().int().positive().optional(),
    oven: z.string().optional(),
    kcal: z.number().optional(),
    foto: z.string().optional(),
    ingredienten: z.array(z.string()).default([]),
    benodigdheden: z.array(z.string()).default([]),
    bereiding: z.array(z.string()).default([]),
  }),
});

export const collections = { recepten };
