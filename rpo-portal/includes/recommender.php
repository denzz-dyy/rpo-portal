<?php
/**
 * RPO Portal — Research Recommender (machine learning)
 *
 * Content-based "similar research" engine using classic information-retrieval ML:
 *
 *   1. Text preparation  — lowercase, tokenize, drop stop-words, light stemming
 *   2. Feature weighting — title x3, research field x2, agenda x2, SDGs x1, abstract x1
 *   3. TF-IDF vectors    — tf = 1 + ln(count);  idf = ln((1 + N) / (1 + df)) + 1
 *   4. Cosine similarity — vectors are L2-normalised, so similarity = dot product
 *
 * Pure PHP (no extensions, no external service) so it runs on a default XAMPP install.
 * The model is rebuilt per request from the research_works table, which is fast for
 * the few hundred records a college directory holds. For thousands of records, cache
 * the result of rec_build_model() (e.g. serialize() to a file keyed by MAX(updated_at)).
 *
 * Requires config/database.php to already be included.
 */

/** Words that carry no topical meaning (English + generic research-title filler). */
function rec_stopwords(): array {
    static $set = null;
    if ($set !== null) return $set;
    $words = 'a about above after again all also am an and any are as at be because been before being below '
           . 'between both but by can could did do does doing down during each few for from further had has have '
           . 'having he her here hers him his how i if in into is it its just me more most my no nor not now of '
           . 'off on once only or other our out over own same she should so some such than that the their them '
           . 'then there these they this those through to too under until up very was we were what when where '
           . 'which while who whom why will with would you your us '
           . 'study studies using use used based among towards toward approach case analysis impact effect effects '
           . 'research development system systems';
    $set = array_fill_keys(explode(' ', $words), true);
    return $set;
}

/** Very light suffix stripping so "navigation"/"navigating" and "libraries"/"library" line up. */
function rec_stem(string $w): string {
    $len = strlen($w);
    if ($len > 5 && substr($w, -3) === 'ies') return substr($w, 0, -3) . 'y';
    if ($len > 6 && substr($w, -3) === 'ing') return substr($w, 0, -3);
    if ($len > 5 && substr($w, -2) === 'ed')  return substr($w, 0, -2);
    if ($len > 4 && substr($w, -2) === 'es')  return substr($w, 0, -2);
    if ($len > 3 && substr($w, -1) === 's' && substr($w, -2) !== 'ss') return substr($w, 0, -1);
    return $w;
}

/**
 * Turn text into a list of stemmed tokens. When $surface is given, remembers one
 * readable original word per stem (used to show "shared keywords" to humans).
 */
function rec_tokenize(string $text, ?array &$surface = null): array {
    $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $parts = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stop  = rec_stopwords();
    $out   = [];
    foreach ($parts as $p) {
        if (strlen($p) < 2 || isset($stop[$p]) || ctype_digit($p)) continue;
        $stem = rec_stem($p);
        if ($surface !== null && !isset($surface[$stem])) $surface[$stem] = $p;
        $out[] = $stem;
    }
    return $out;
}

/** Weighted term-frequency vector for one record: field text repeated by its weight. */
function rec_term_counts(array $row, array &$surface): array {
    $fields = [
        [$row['title']          ?? '', 3],
        [$row['field_category'] ?? '', 2],
        [$row['agenda_text']    ?? '', 2],
        [$row['sdg_text']       ?? '', 1],
        [$row['abstract']       ?? '', 1],
    ];
    $counts = [];
    foreach ($fields as [$text, $weight]) {
        if ($text === '') continue;
        foreach (rec_tokenize((string) $text, $surface) as $tok) {
            $counts[$tok] = ($counts[$tok] ?? 0) + $weight;
        }
    }
    return $counts;
}

/** Scale a sparse vector to unit length. */
function rec_normalize(array $vec): array {
    $sum = 0.0;
    foreach ($vec as $w) $sum += $w * $w;
    if ($sum <= 0) return [];
    $norm = sqrt($sum);
    foreach ($vec as $t => $w) $vec[$t] = $w / $norm;
    return $vec;
}

/** Turn raw term counts into an L2-normalised TF-IDF vector. */
function rec_vectorize(array $counts, array $idf): array {
    $vec = [];
    foreach ($counts as $term => $c) {
        if (!isset($idf[$term])) continue;          // unseen term: no weight
        $vec[$term] = (1 + log($c)) * $idf[$term];
    }
    return rec_normalize($vec);
}

/**
 * Build the in-memory model from an array of research rows (id, title, abstract,
 * field_category, agenda_text, sdg_text, ...). Database-independent so it can be tested.
 *
 * @return array{docs:array,vecs:array,idf:array,surface:array}
 */
function rec_build_model_from_rows(array $rows): array {
    $surface = [];
    $counts  = [];
    $docs    = [];
    $df      = [];
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        $docs[$id]   = $r;
        $counts[$id] = rec_term_counts($r, $surface);
        foreach (array_keys($counts[$id]) as $term) $df[$term] = ($df[$term] ?? 0) + 1;
    }
    $n   = max(1, count($docs));
    $idf = [];
    foreach ($df as $term => $d) $idf[$term] = log((1 + $n) / (1 + $d)) + 1;

    $vecs = [];
    foreach ($counts as $id => $c) $vecs[$id] = rec_vectorize($c, $idf);

    return ['docs' => $docs, 'vecs' => $vecs, 'idf' => $idf, 'surface' => $surface];
}

/** Load every research work (with agenda + SDG text) and build the model. */
function rec_build_model(): array {
    $sql = 'SELECT rw.id, rw.title, rw.abstract, rw.category, rw.field_category,
                   rw.research_year, rw.status,
                   (SELECT GROUP_CONCAT(ra.title SEPARATOR " ")
                      FROM research_work_agenda wa
                      JOIN research_agenda_items ra ON ra.id = wa.agenda_id
                     WHERE wa.research_work_id = rw.id) AS agenda_text,
                   (SELECT GROUP_CONCAT(s.title SEPARATOR " ")
                      FROM research_work_sdgs ws
                      JOIN sdgs s ON s.id = ws.sdg_id
                     WHERE ws.research_work_id = rw.id) AS sdg_text
            FROM research_works rw';
    return rec_build_model_from_rows(get_db()->query($sql)->fetchAll());
}

/** Cosine similarity of two unit vectors + the terms that contributed most. */
function rec_compare(array $a, array $b, array $surface, int $topTerms = 4): array {
    if (count($a) > count($b)) { [$a, $b] = [$b, $a]; }   // iterate the smaller one
    $score = 0.0;
    $parts = [];
    foreach ($a as $term => $wa) {
        if (isset($b[$term])) {
            $c = $wa * $b[$term];
            $score += $c;
            $parts[$term] = $c;
        }
    }
    arsort($parts);
    $shared = [];
    foreach (array_slice(array_keys($parts), 0, $topTerms) as $t) {
        $shared[] = $surface[$t] ?? $t;
    }
    return [min(1.0, $score), $shared];
}

/** Public shape of one recommendation row. */
function rec_result_row(array $doc, float $score, array $shared): array {
    return [
        'id'       => (int) $doc['id'],
        'title'    => $doc['title'],
        'category' => $doc['category'] ?? '',
        'year'     => (int) ($doc['research_year'] ?? 0),
        'status'   => $doc['status'] ?? null,
        'abstract' => $doc['abstract'] ?? '',
        'score'    => round($score, 4),
        'shared'   => $shared,
    ];
}

/**
 * Research works most similar to the given one (excluding itself).
 * Only returns matches above $minScore so weak/unrelated items are not suggested.
 */
function rec_similar_to_work(int $workId, int $limit = 5, float $minScore = 0.08, ?array $model = null): array {
    $model = $model ?? rec_build_model();
    if (empty($model['vecs'][$workId])) return [];
    $target = $model['vecs'][$workId];

    $scored = [];
    foreach ($model['vecs'] as $id => $vec) {
        if ($id === $workId || !$vec) continue;
        [$score, $shared] = rec_compare($target, $vec, $model['surface']);
        if ($score >= $minScore) {
            $scored[] = rec_result_row($model['docs'][$id], $score, $shared);
        }
    }
    usort($scored, fn($x, $y) => $y['score'] <=> $x['score']);
    return array_slice($scored, 0, $limit);
}

/**
 * Free-text search: rank research works against an arbitrary question or keywords.
 * Used by the AI chat box to find relevant directory entries to ground its answer.
 */
function rec_search(string $query, int $limit = 4, float $minScore = 0.10, ?array $model = null): array {
    $model = $model ?? rec_build_model();
    $surface = $model['surface'];
    $counts  = [];
    foreach (rec_tokenize($query, $surface) as $tok) $counts[$tok] = ($counts[$tok] ?? 0) + 1;
    $q = rec_vectorize($counts, $model['idf']);
    if (!$q) return [];

    $scored = [];
    foreach ($model['vecs'] as $id => $vec) {
        if (!$vec) continue;
        [$score, $shared] = rec_compare($q, $vec, $model['surface']);
        if ($score >= $minScore) {
            $scored[] = rec_result_row($model['docs'][$id], $score, $shared);
        }
    }
    usort($scored, fn($x, $y) => $y['score'] <=> $x['score']);
    return array_slice($scored, 0, $limit);
}
