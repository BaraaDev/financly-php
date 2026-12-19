<?php

use App\Support\Benchmark\SchemaNormalizer;

it('keeps only the schema statements of a pg_dump', function () {
    $dump = <<<'SQL'
        --
        -- PostgreSQL database dump
        --
        \restrict yHoxOO7soF1IQBP6EX8xdgv0mtUoqE9o1ZGgMVD6EzFF0zKLzaa5p1O9Eyl8Cl5

        SET statement_timeout = 0;
        SELECT pg_catalog.set_config('search_path', '', false);

        CREATE TABLE public.users (
            id bigint NOT NULL
        );

        ALTER TABLE public.users OWNER TO root;
        ALTER TABLE ONLY public.users ADD CONSTRAINT users_pkey PRIMARY KEY (id);

        \unrestrict yHoxOO7soF1IQBP6EX8xdgv0mtUoqE9o1ZGgMVD6EzFF0zKLzaa5p1O9Eyl8Cl5
        SQL;

    expect((new SchemaNormalizer)->normalize($dump))->toBe(<<<'SQL'
        CREATE TABLE public.users (
            id bigint NOT NULL
        );
        ALTER TABLE ONLY public.users ADD CONSTRAINT users_pkey PRIMARY KEY (id);

        SQL);
});

it('gives the same result for dumps that differ only in their restrict keys', function () {
    $first = "\\restrict aaa\nCREATE TABLE public.users ();\n\\unrestrict aaa\n";
    $second = "\\restrict bbb\nCREATE TABLE public.users ();\n\\unrestrict bbb\n";

    $normalizer = new SchemaNormalizer;

    expect($normalizer->normalize($first))->toBe($normalizer->normalize($second));
});
