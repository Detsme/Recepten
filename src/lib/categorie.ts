import { categorieen } from '../content.config';

export type Categorie = (typeof categorieen)[number];

export const catSlug = (c: string) => c.toLowerCase();

export const catInfo: Record<Categorie, { emoji: string; meervoud: string; kop: string }> = {
  Voorgerecht: { emoji: '🥗', meervoud: 'Voorgerechten', kop: 'Feestelijke voorgerechten' },
  Hoofdgerecht: { emoji: '🍲', meervoud: 'Hoofdgerechten', kop: 'Vertrouwde hoofdgerechten' },
  Bijgerecht: { emoji: '🥕', meervoud: 'Bijgerechten & sauzen', kop: 'Bijgerechten & sauzen' },
  Nagerecht: { emoji: '🍮', meervoud: 'Nagerechten', kop: 'Zoete nagerechten' },
  Gebak: { emoji: '🥧', meervoud: 'Gebak', kop: 'Taarten & gebak' },
  Overig: { emoji: '🍴', meervoud: 'Overig', kop: 'Van alles wat' },
};
