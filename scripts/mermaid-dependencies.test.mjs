import assert from 'node:assert/strict';
import test from 'node:test';
import ELK from 'elkjs/lib/elk.bundled.js';

test('reviewed ELK release lays out connected nodes through the bundled API', async () => {
  const elk = new ELK();
  const graph = await elk.layout({
    id: 'root',
    layoutOptions: { 'elk.algorithm': 'layered', 'elk.direction': 'RIGHT' },
    children: [
      { id: 'a', width: 80, height: 30 },
      { id: 'b', width: 80, height: 30 },
    ],
    edges: [{ id: 'ab', sources: ['a'], targets: ['b'] }],
  });
  assert.ok(graph.children[1].x > graph.children[0].x);
  assert.equal(graph.edges[0].sections.length, 1);
  assert.ok(Number.isFinite(graph.width) && graph.width > 0);
});
