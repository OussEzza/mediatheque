<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Enum\ContributorRole as R;
use App\Enum\MediaType as T;

/** Realistic demo catalogue. ISBNs are format-valid samples (not all are real editions). */
final class CatalogData
{
    /**
     * Each row: [title, type, language, publisher, year, [[name, role], ...], editionsCount, replacementPriceCents]
     *
     * @return list<array{0:string,1:T,2:string,3:string,4:int,5:list<array{0:string,1:R}>,6:int,7:int}>
     */
    public static function works(): array
    {
        $a = R::Author;
        $tr = R::Translator;
        $il = R::Illustrator;
        $di = R::Director;

        return [
            ['Le Petit Prince', T::Book, 'fr', 'Gallimard', 1999, [['Antoine de Saint-Exupéry', $a]], 2, 9000],
            ["L'Étranger", T::Book, 'fr', 'Gallimard', 1972, [['Albert Camus', $a]], 1, 8000],
            ['La Peste', T::Book, 'fr', 'Gallimard', 1972, [['Albert Camus', $a]], 1, 8000],
            ['Les Misérables', T::Book, 'fr', 'Livre de Poche', 1998, [['Victor Hugo', $a]], 2, 12000],
            ['Notre-Dame de Paris', T::Book, 'fr', 'Livre de Poche', 2002, [['Victor Hugo', $a]], 1, 9000],
            ['Germinal', T::Book, 'fr', 'Pocket', 2005, [['Émile Zola', $a]], 1, 7000],
            ['Madame Bovary', T::Book, 'fr', 'Folio', 2001, [['Gustave Flaubert', $a]], 1, 7000],
            ['Le Comte de Monte-Cristo', T::Book, 'fr', 'Livre de Poche', 2010, [['Alexandre Dumas', $a]], 1, 11000],
            ['Le Rouge et le Noir', T::Book, 'fr', 'Folio', 2000, [['Stendhal', $a]], 1, 7000],
            ['Candide', T::Book, 'fr', 'Folio', 1992, [['Voltaire', $a]], 1, 5000],
            ['Les Fleurs du mal', T::Book, 'fr', 'Folio', 1996, [['Charles Baudelaire', $a]], 1, 6000],
            ['Le Pain nu', T::Book, 'fr', 'Seuil', 1997, [['Mohamed Choukri', $a]], 1, 7500],
            ['La Boîte à merveilles', T::Book, 'fr', 'Seuil', 1996, [['Ahmed Sefrioui', $a]], 1, 6500],
            ['Le Passé simple', T::Book, 'fr', 'Folio', 2001, [['Driss Chraïbi', $a]], 1, 7000],
            ["L'Enfant de sable", T::Book, 'fr', 'Seuil', 1985, [['Tahar Ben Jelloun', $a]], 1, 7500],
            ['La Nuit sacrée', T::Book, 'fr', 'Seuil', 1987, [['Tahar Ben Jelloun', $a]], 1, 7500],
            ['Chanson douce', T::Book, 'fr', 'Gallimard', 2016, [['Leïla Slimani', $a]], 1, 9000],
            ["Harry Potter à l'école des sorciers", T::Book, 'fr', 'Gallimard Jeunesse', 1998, [['J. K. Rowling', $a], ['Jean-François Ménard', $tr]], 2, 10000],
            ['1984', T::Book, 'fr', 'Folio', 1972, [['George Orwell', $a], ['Amélie Audiberti', $tr]], 2, 8000],
            ['Le Seigneur des anneaux : La Communauté de l\'anneau', T::Book, 'fr', 'Christian Bourgois', 1972, [['J. R. R. Tolkien', $a], ['Francis Ledoux', $tr]], 1, 14000],
            ['Le Hobbit', T::Book, 'fr', 'Hachette', 1976, [['J. R. R. Tolkien', $a], ['Francis Ledoux', $tr]], 1, 9000],
            ['Dune', T::Book, 'fr', 'Pocket', 2012, [['Frank Herbert', $a], ['Michel Demuth', $tr]], 2, 11000],
            ['Fondation', T::Book, 'fr', 'Folio', 2009, [['Isaac Asimov', $a], ['Jean Rosenthal', $tr]], 1, 8500],
            ["L'Alchimiste", T::Book, 'fr', 'J\'ai lu', 2007, [['Paulo Coelho', $a], ['Jean Orecchioni', $tr]], 1, 7000],
            ['Sapiens : Une brève histoire de l\'humanité', T::Book, 'fr', 'Albin Michel', 2015, [['Yuval Noah Harari', $a], ['Pierre-Emmanuel Dauzat', $tr]], 1, 12000],
            ['Cent ans de solitude', T::Book, 'fr', 'Points', 2002, [['Gabriel García Márquez', $a], ['Claude Durand', $tr]], 1, 8500],
            ['Le Vieil Homme et la mer', T::Book, 'fr', 'Folio', 2000, [['Ernest Hemingway', $a], ['Jean Dutourd', $tr]], 1, 6000],
            ['Crime et Châtiment', T::Book, 'fr', 'Folio', 1995, [['Fiodor Dostoïevski', $a], ['Pierre Pascal', $tr]], 1, 8000],
            ['The Hobbit', T::Book, 'en', 'HarperCollins', 2012, [['J. R. R. Tolkien', $a]], 1, 9000],
            ['Astérix le Gaulois', T::Comic, 'fr', 'Hachette', 1999, [['René Goscinny', $a], ['Albert Uderzo', $il]], 2, 1500],
            ['Tintin au Tibet', T::Comic, 'fr', 'Casterman', 2006, [['Hergé', $a]], 1, 1800],
            ['On a marché sur la Lune', T::Comic, 'fr', 'Casterman', 2006, [['Hergé', $a]], 1, 1800],
            ['Lucky Luke : La Diligence', T::Comic, 'fr', 'Lucky Comics', 2004, [['Morris', $il], ['René Goscinny', $a]], 1, 1500],
            ['Les Schtroumpfs noirs', T::Comic, 'fr', 'Dupuis', 2005, [['Peyo', $a]], 1, 1500],
            ['Persepolis', T::Comic, 'fr', "L'Association", 2007, [['Marjane Satrapi', $a]], 1, 3500],
            ["L'Arabe du futur", T::Comic, 'fr', 'Allary', 2014, [['Riad Sattouf', $a]], 2, 2500],
            ['Blacksad', T::Comic, 'fr', 'Dargaud', 2010, [['Juan Díaz Canales', $a], ['Juanjo Guarnido', $il]], 1, 3000],
            ['Maus', T::Comic, 'fr', 'Flammarion', 1998, [['Art Spiegelman', $a], ['Judith Ertel', $tr]], 1, 3500],
            ['Gaston Lagaffe : Gare aux gaffes', T::Comic, 'fr', 'Dupuis', 2009, [['André Franquin', $a]], 1, 1500],
            ['Le Secret de l\'Espadon', T::Comic, 'fr', 'Blake et Mortimer', 2003, [['Edgar P. Jacobs', $a]], 1, 2000],
            ['Inception', T::Dvd, 'en', 'Warner Bros.', 2010, [['Christopher Nolan', $di]], 1, 2500],
            ['Interstellar', T::Dvd, 'en', 'Paramount', 2014, [['Christopher Nolan', $di]], 1, 2500],
            ['Intouchables', T::Dvd, 'fr', 'Gaumont', 2011, [['Olivier Nakache', $di], ['Éric Toledano', $di]], 1, 2000],
            ["Le Fabuleux Destin d'Amélie Poulain", T::Dvd, 'fr', 'Studio Canal', 2001, [['Jean-Pierre Jeunet', $di]], 1, 2000],
            ['Le Parrain', T::Dvd, 'en', 'Paramount', 1972, [['Francis Ford Coppola', $di]], 1, 2500],
            ['Casablanca', T::Dvd, 'en', 'Warner Bros.', 1942, [['Michael Curtiz', $di]], 1, 2000],
            ['Parasite', T::Dvd, 'ko', 'Bac Films', 2019, [['Bong Joon-ho', $di]], 1, 2500],
            ['Much Loved', T::Dvd, 'fr', 'Ad Vitam', 2015, [['Nabil Ayouch', $di]], 1, 2000],
            ['Les Chevaux de Dieu', T::Dvd, 'fr', 'Pyramide', 2012, [['Nabil Ayouch', $di]], 1, 2000],
            ['Le Voyage de Chihiro', T::Dvd, 'ja', 'Studio Ghibli', 2001, [['Hayao Miyazaki', $di]], 1, 2500],
            ['La Haine', T::Dvd, 'fr', 'Studio Canal', 1995, [['Mathieu Kassovitz', $di]], 1, 2000],
            ['Titanic', T::Dvd, 'en', 'Paramount', 1997, [['James Cameron', $di]], 1, 2500],
            ['Gladiator', T::Dvd, 'en', 'Universal', 2000, [['Ridley Scott', $di]], 1, 2500],
            ['WALL-E', T::Dvd, 'en', 'Disney Pixar', 2008, [['Andrew Stanton', $di]], 1, 2500],
        ];
    }

    /** Verified Open Library cover URLs for classic demo titles.
     *
     * @return array<string, string>
     */
    public static function coverUrls(): array
    {
        return [
            'Le Petit Prince' => 'https://covers.openlibrary.org/b/id/7268667-L.jpg',
            'La Peste' => 'https://covers.openlibrary.org/b/id/14831798-L.jpg',
            'Les Misérables' => 'https://covers.openlibrary.org/b/id/14832159-L.jpg',
            'Notre-Dame de Paris' => 'https://covers.openlibrary.org/b/id/103905-L.jpg',
            'Germinal' => 'https://covers.openlibrary.org/b/id/104252-L.jpg',
            'Madame Bovary' => 'https://covers.openlibrary.org/b/id/9267027-L.jpg',
            'Le Comte de Monte-Cristo' => 'https://covers.openlibrary.org/b/id/14564134-L.jpg',
            'Le Rouge et le Noir' => 'https://covers.openlibrary.org/b/id/104272-L.jpg',
            'Candide' => 'https://covers.openlibrary.org/b/id/12736203-L.jpg',
            'Les Fleurs du mal' => 'https://covers.openlibrary.org/b/id/13288730-L.jpg',
            "Harry Potter à l'école des sorciers" => 'https://covers.openlibrary.org/b/id/7355968-L.jpg',
            '1984' => 'https://covers.openlibrary.org/b/id/15286255-L.jpg',
            "Le Seigneur des anneaux : La Communauté de l'anneau" => 'https://covers.openlibrary.org/b/id/11204800-L.jpg',
            'Le Hobbit' => 'https://covers.openlibrary.org/b/id/12649317-L.jpg',
            'The Hobbit' => 'https://covers.openlibrary.org/b/id/12649317-L.jpg',
            'Dune' => 'https://covers.openlibrary.org/b/id/15110282-L.jpg',
            'Fondation' => 'https://covers.openlibrary.org/b/id/9300825-L.jpg',
            "L'Alchimiste" => 'https://covers.openlibrary.org/b/id/15091614-L.jpg',
            "Sapiens : Une brève histoire de l'humanité" => 'https://covers.openlibrary.org/b/id/14369194-L.jpg',
            'Le Vieil Homme et la mer' => 'https://covers.openlibrary.org/b/id/15266921-L.jpg',
            'Crime et Châtiment' => 'https://covers.openlibrary.org/b/id/14935910-L.jpg',
            'Persepolis' => 'https://covers.openlibrary.org/b/id/9395927-L.jpg',
            'Maus' => 'https://covers.openlibrary.org/b/id/9243288-L.jpg',
            'Astérix le Gaulois' => 'https://covers.openlibrary.org/b/id/12992923-L.jpg',
        ];
    }

    /** Computes a valid ISBN-13 from a 12-digit prefix. */
    public static function isbn13(string $prefix12): string
    {
        $sum = 0;
        foreach (str_split($prefix12) as $i => $d) {
            $sum += (int) $d * (0 === $i % 2 ? 1 : 3);
        }

        return $prefix12.((10 - $sum % 10) % 10);
    }
}