<?php

declare(strict_types=1);

namespace App\Application\PassageRetrieval;

use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class PassageSearchTerms
{
    private const string STEMMED_QUERY = <<<'SQL'
        (SELECT string_agg(quote_literal(term), ' | ')::tsquery
         FROM unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term))
        SQL;

    private const string STEMMED_MATCH = 'p.stemmed_search_vector @@ ' . self::STEMMED_QUERY;
    private const string STEMMED_RANK = 'ts_rank(p.stemmed_search_vector, ' . self::STEMMED_QUERY . ', 32) AS passage_relevance';
    private const string RANK_ORDER = 'supersession_rank ASC NULLS FIRST, matched_identifiers DESC, keyword_relevance DESC, matched_keywords DESC, passage_relevance DESC NULLS LAST, uid, passage_ordinal';
    private const string RANK_PER_PAGE = 'row_number() OVER (PARTITION BY uid ORDER BY ' . self::RANK_ORDER . ') AS page_rank';

    private const string IDENTIFIER_MATCH = <<<'SQL'
        (p.search_vector @@ phraseto_tsquery('simple', ?)
         AND (p.excerpt ~* ? OR p.heading_path::text ~* ?))
        SQL;

    private const string IDENTIFIER_COUNT = <<<'SQL'
        (SELECT count(*) FROM jsonb_to_recordset(CAST(? AS jsonb)) AS identifiers(term text, pattern text)
         WHERE p.search_vector @@ phraseto_tsquery('simple', identifiers.term)
           AND (p.excerpt ~* identifiers.pattern OR p.heading_path::text ~* identifiers.pattern))
        SQL;
    private const string KEYWORD_COUNT = <<<'SQL'
        (SELECT count(*) FROM unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term)
         WHERE term = ANY(tsvector_to_array(p.stemmed_search_vector)))
        SQL;
    private const string KEYWORD_COVERAGE = <<<'SQL'
        count(*) FILTER (WHERE term = ANY(tsvector_to_array(p.stemmed_search_vector))) AS matched_keywords,
        count(*) FILTER (WHERE term = ANY(tsvector_to_array(to_tsvector('english', pages.title)))) AS title_keywords
        SQL;
    private const string IDENTIFIER_COUNT_COLUMN = self::IDENTIFIER_COUNT . ' AS matched_identifiers';
    private const string MIN_KEYWORDS = self::KEYWORD_COUNT . ' >= ?';
    private const string MIN_TERMS = '(' . self::KEYWORD_COUNT . ' + ' . self::IDENTIFIER_COUNT . ') >= ?';

    public string $keywords;
    /** @var list<string> */
    public array $identifiers;

    public function __construct(string $query)
    {
        preg_match_all('/[\p{L}\p{N}]+(?:[_.-][\p{L}\p{N}]+)*/u', mb_strtolower($query), $matches);
        $keywords = [];
        $identifiers = [];

        foreach (array_unique($matches[0]) as $term) {
            if (str_contains($term, '_') || preg_match('/[.-]/', $term) === 1 && preg_match('/\p{N}/u', $term) === 1) {
                $identifiers[] = $term;
            } else {
                $keywords[] = $term;
            }
        }

        $this->keywords = implode(' ', $keywords);
        $this->identifiers = $identifiers;
    }

    /** @param Builder<Page> $query */
    public function restrict(Builder $query, int $minimumMatches): void
    {
        $query->where(function (Builder $matching): void {
            $matching->whereRaw(self::STEMMED_MATCH, [$this->keywords]);

            foreach ($this->identifiers as $identifier) {
                $pattern = $this->identifierPattern($identifier);
                $matching->orWhereRaw(self::IDENTIFIER_MATCH, [$identifier, $pattern, $pattern]);
            }
        });
        if ($minimumMatches <= 1) {
            return;
        }
        if ($this->identifiers === []) {
            $query->whereRaw(self::MIN_KEYWORDS, [$this->keywords, $minimumMatches]);

            return;
        }
        $query->whereRaw(self::MIN_TERMS, [$this->keywords, $this->encodedIdentifiers(), $minimumMatches]);
    }

    public function count(): int
    {
        $keywords = DB::scalar("SELECT cardinality(tsvector_to_array(to_tsvector('english', ?)))", [$this->keywords]);

        return (is_numeric($keywords) ? (int) $keywords : 0) + count($this->identifiers);
    }

    /**
     * @param Builder<Page> $query
     * @return Builder<Page>
     */
    public function rank(Builder $query, int $maxPerPage): Builder
    {
        if ($this->identifiers === []) {
            $query->selectRaw('0 AS matched_identifiers');
        } else {
            $query->selectRaw(self::IDENTIFIER_COUNT_COLUMN, [$this->encodedIdentifiers()]);
        }

        // Prefer distinct query words in the title before frequency and heading
        // weights. A title match can outweigh one extra word elsewhere.
        $coverage = DB::query()->selectRaw(self::KEYWORD_COVERAGE)
            ->fromRaw("unnest(tsvector_to_array(to_tsvector('english', ?))) AS terms(term)", [$this->keywords]);
        $query->joinLateral($coverage, 'coverage')->addSelect('coverage.matched_keywords', 'p.ordinal as passage_ordinal')
            ->selectRaw('2 * coverage.matched_keywords + 3 * coverage.title_keywords AS keyword_relevance')
            ->selectRaw(self::STEMMED_RANK, [$this->keywords]);

        // Apply the per-artifact limit before taking the global window. A page
        // with many strong passages otherwise forces repeated ranking queries.
        $perPage = DB::query()->fromSub($query, 'scored_passages')->select('scored_passages.*')
            ->selectRaw(self::RANK_PER_PAGE);

        return Page::query()->fromSub($perPage, 'diversified_passages')
            ->where('page_rank', '<=', $maxPerPage)->orderByRaw(self::RANK_ORDER);
    }

    private function encodedIdentifiers(): string
    {
        $identifiers = array_map(fn (string $term): array => [
            'term' => $term,
            'pattern' => $this->identifierPattern($term),
        ], $this->identifiers);

        return json_encode($identifiers, JSON_THROW_ON_ERROR);
    }

    private function identifierPattern(string $identifier): string
    {
        return '(?<![[:alnum:]_])(?<![[:alnum:]_][.-])' . preg_quote($identifier)
            . '(?![[:alnum:]_]|[.-][[:alnum:]_])';
    }
}
