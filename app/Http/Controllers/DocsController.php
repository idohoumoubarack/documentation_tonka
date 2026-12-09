<?php

namespace App\Http\Controllers;

use App\Support\Docs;
use Illuminate\Http\Request;

class DocsController extends Controller
{
    public function __construct(private Docs $docs)
    {
    }

    public function home()
    {
        $doc = $this->docs->home();

        abort_if($doc === null, 500, 'Documentation introuvable.');

        return view('docs.home', [
            'doc' => $doc,
            'rendered' => $this->docs->render($doc, home: true),
            'neighbours' => $this->docs->neighbours($doc['slug']),
        ]);
    }

    public function show(string $slug)
    {
        $doc = $this->docs->find($slug);

        abort_if($doc === null || $doc['number'] === null, 404);

        return view('docs.show', [
            'doc' => $doc,
            'rendered' => $this->docs->render($doc),
            'neighbours' => $this->docs->neighbours($slug),
        ]);
    }

    public function search(Request $request)
    {
        $query = trim((string) $request->query('q', ''));

        return view('docs.search', [
            'query' => $query,
            'results' => $this->docs->search($query),
        ]);
    }
}
