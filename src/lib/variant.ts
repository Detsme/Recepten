// Which build this is: the normal site, or the variant for cooking clubs (DETSME_VARIANT=club).
// The club variant is served by public/club/ (PHP), which fills in the placeholders below per club.
export const isClub = process.env.DETSME_VARIANT === 'club';

/** Replaced by PHP with the name of the club, e.g. "Kookclub De Pollepel". */
export const CLUB_NAAM = '__CLUB_NAAM__';
