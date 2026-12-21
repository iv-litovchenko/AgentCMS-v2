import { drag as d3Drag } from 'd3-drag';
import { forceCenter, forceCollide, forceLink, forceManyBody, forceSimulation } from 'd3-force';
import { select } from 'd3-selection';
import { zoom, zoomIdentity } from 'd3-zoom';

var MOUNT_SELECTOR = '[data-storages-force-graph-mount]';
var instancesByMount = new WeakMap();

var TYPE_COLORS = {
  root: { fill: '#18181b', stroke: '#3f3f46', glow: 'rgba(24,24,27,0.35)' },
  vault: { fill: '#4f46e5', stroke: '#6366f1', glow: 'rgba(99,102,241,0.45)' },
  section: { fill: '#0d9488', stroke: '#14b8a6', glow: 'rgba(20,184,166,0.4)' },
  interest: { fill: '#7c3aed', stroke: '#a78bfa', glow: 'rgba(167,139,250,0.45)' },
};

function nodeRadius(type) {
  if (type === 'root') {
    return 14;
  }
  if (type === 'vault') {
    return 10;
  }
  if (type === 'interest') {
    return 5.5;
  }
  return 5;
}

function normalizeFilter(value) {
  if (typeof value !== 'string') {
    return '';
  }
  return value.trim().toLowerCase();
}

function parsePayload(mountEl) {
  var interestRoot = mountEl.closest('[data-interest-matrix-force-graph]');
  if (interestRoot !== null) {
    var interestDataEl = interestRoot.querySelector('[data-interest-matrix-force-graph-data]');
    if (interestDataEl === null) {
      var interestSection = mountEl.closest('[data-interest-matrix-section]');
      if (interestSection !== null) {
        interestDataEl = interestSection.querySelector('[data-interest-matrix-force-graph-data]');
      }
    }
    if (interestDataEl !== null) {
      try {
        return JSON.parse(interestDataEl.textContent);
      } catch (interestParseErr) {
        return null;
      }
    }
  }
  var panel = mountEl.closest('[data-storages-panel]');
  if (panel === null) {
    return null;
  }
  var dataEl = panel.querySelector('[data-storages-force-graph-data]');
  if (dataEl === null) {
    return null;
  }
  try {
    return JSON.parse(dataEl.textContent);
  } catch (parseErr) {
    return null;
  }
}

function StoragesForceGraph(mountEl, payload) {
  this.mountEl = mountEl;
  this.payload = payload;
  this.filterQuery = '';
  this.hoveredId = '';
  this.selectedId = '';
  this.simulation = null;
  this.zoomLayer = null;
  this.svg = null;
  this.linkSelection = null;
  this.nodeSelection = null;
  this.labelSelection = null;
  this.nodes = [];
  this.links = [];
  this.width = 0;
  this.height = 0;
  this.resizeObserver = null;
  this._buildGraph();
  this._bindResize();
}

StoragesForceGraph.prototype.destroy = function destroy() {
  if (this.simulation !== null) {
    this.simulation.stop();
    this.simulation = null;
  }
  if (this.resizeObserver !== null) {
    this.resizeObserver.disconnect();
    this.resizeObserver = null;
  }
  if (this.svg !== null) {
    this.svg.remove();
    this.svg = null;
  }
  instancesByMount.delete(this.mountEl);
};

StoragesForceGraph.prototype.setFilter = function setFilter(query) {
  this.filterQuery = normalizeFilter(query);
  this._applyVisualState();
};

StoragesForceGraph.prototype._buildGraph = function _buildGraph() {
  var self = this;
  var rawNodes = this.payload.nodes;
  var rawLinks = this.payload.links;
  var ni = 0;
  var li = 0;
  this.nodes = [];
  this.links = [];
  if (!Array.isArray(rawNodes)) {
    return;
  }
  for (ni = 0; ni < rawNodes.length; ni = ni + 1) {
    var srcNode = rawNodes[ni];
    if (typeof srcNode.id !== 'string') {
      continue;
    }
    var nodeType = srcNode.type;
    if (typeof nodeType !== 'string') {
      nodeType = 'section';
    }
    var labelText = srcNode.label;
    if (typeof labelText !== 'string') {
      labelText = srcNode.id;
    }
    var hrefText = '';
    if (typeof srcNode.href === 'string') {
      hrefText = srcNode.href;
    }
    var filterText = '';
    if (typeof srcNode.filter === 'string') {
      filterText = srcNode.filter;
    }
    this.nodes.push({
      id: srcNode.id,
      type: nodeType,
      label: labelText,
      href: hrefText,
      filter: filterText,
      x: 0,
      y: 0,
      vx: 0,
      vy: 0,
    });
  }
  if (!Array.isArray(rawLinks)) {
    return;
  }
  for (li = 0; li < rawLinks.length; li = li + 1) {
    var srcLink = rawLinks[li];
    if (typeof srcLink.source !== 'string' || typeof srcLink.target !== 'string') {
      continue;
    }
    this.links.push({
      source: srcLink.source,
      target: srcLink.target,
    });
  }

  this._measure();
  var graphAriaLabel = 'Интерактивный граф хранилищ';
  if (this.mountEl.closest('[data-interest-matrix-force-graph]') !== null) {
    graphAriaLabel = 'Интерактивный граф банка интересов';
  }
  var svg = select(this.mountEl)
    .append('svg')
    .attr('class', 'storages-force-graph__svg block h-full w-full select-none')
    .attr('role', 'img')
    .attr('aria-label', graphAriaLabel);

  this.svg = svg;

  var zoomLayer = svg.append('g').attr('class', 'storages-force-graph__zoom-layer');
  this.zoomLayer = zoomLayer;

  var linkLayer = zoomLayer.append('g').attr('class', 'storages-force-graph__links');
  var nodeLayer = zoomLayer.append('g').attr('class', 'storages-force-graph__nodes');
  var labelLayer = zoomLayer.append('g').attr('class', 'storages-force-graph__labels');

  this.linkSelection = linkLayer
    .selectAll('line')
    .data(this.links)
    .join('line')
    .attr('stroke', '#d4d4d8')
    .attr('stroke-opacity', 0.55)
    .attr('stroke-width', 1.15);

  this.nodeSelection = nodeLayer
    .selectAll('circle')
    .data(this.nodes, function (d) {
      return d.id;
    })
    .join('circle')
    .attr('r', function (d) {
      return nodeRadius(d.type);
    })
    .attr('fill', function (d) {
      var palette = TYPE_COLORS[d.type];
      if (!palette) {
        return '#a1a1aa';
      }
      return palette.fill;
    })
    .attr('stroke', function (d) {
      var palette = TYPE_COLORS[d.type];
      if (!palette) {
        return '#71717a';
      }
      return palette.stroke;
    })
    .attr('stroke-width', 1.5)
    .style('cursor', function (d) {
      if (d.href !== '') {
        return 'pointer';
      }
      return 'grab';
    })
    .on('mouseenter', function (event, d) {
      self.hoveredId = d.id;
      self._applyVisualState();
    })
    .on('mouseleave', function () {
      self.hoveredId = '';
      self._applyVisualState();
    })
    .on('click', function (event, d) {
      event.stopPropagation();
      if (d.href !== '') {
        window.location.href = d.href;
      }
    });

  this.labelSelection = labelLayer
    .selectAll('text')
    .data(this.nodes, function (d) {
      return d.id;
    })
    .join('text')
    .text(function (d) {
      return d.label;
    })
    .attr('font-size', function (d) {
      if (d.type === 'root') {
        return '11px';
      }
      if (d.type === 'vault') {
        return '10px';
      }
      return '8px';
    })
    .attr('font-family', 'ui-sans-serif, system-ui, sans-serif')
    .attr('fill', '#3f3f46')
    .attr('text-anchor', 'middle')
    .attr('dy', function (d) {
      return nodeRadius(d.type) + 12;
    })
    .attr('pointer-events', 'none');

  var zoomBehavior = zoom()
    .scaleExtent([0.25, 4])
    .on('zoom', function (event) {
      zoomLayer.attr('transform', event.transform);
    });

  svg.call(zoomBehavior).on('dblclick.zoom', null);
  svg.call(zoomBehavior.transform, zoomIdentity.translate(this.width / 2, this.height / 2).scale(0.95).translate(-this.width / 2, -this.height / 2));

  var linkForce = forceLink(this.links)
    .id(function (d) {
      return d.id;
    })
    .distance(function (link) {
      var targetId = link.target;
      if (typeof targetId === 'object' && targetId !== null && typeof targetId.id === 'string') {
        targetId = targetId.id;
      }
      if (typeof targetId === 'string' && targetId.indexOf('section:') === 0) {
        return 42;
      }
      return 88;
    })
    .strength(0.72);

  var chargeStrength = -118;
  if (this.nodes.length > 80) {
    chargeStrength = -78;
  }
  if (this.nodes.length > 160) {
    chargeStrength = -52;
  }

  var simulation = forceSimulation(this.nodes)
    .force(
      'link',
      linkForce
    )
    .force('charge', forceManyBody().strength(chargeStrength).distanceMax(280))
    .force('center', forceCenter(this.width / 2, this.height / 2))
    .force(
      'collide',
      forceCollide(function (d) {
        return nodeRadius(d.type) + 3;
      })
    )
    .velocityDecay(0.38)
    .alpha(1)
    .alphaDecay(0.028);

  this.simulation = simulation;

  var dragBehavior = d3Drag()
    .on('start', function (event, d) {
      if (!event.active) {
        simulation.alphaTarget(0.22).restart();
      }
      d.fx = d.x;
      d.fy = d.y;
    })
    .on('drag', function (event, d) {
      d.fx = event.x;
      d.fy = event.y;
    })
    .on('end', function (event, d) {
      if (!event.active) {
        simulation.alphaTarget(0);
      }
      d.fx = null;
      d.fy = null;
    });

  this.nodeSelection.call(dragBehavior);

  simulation.on('tick', function () {
    self.linkSelection
      .attr('x1', function (d) {
        return d.source.x;
      })
      .attr('y1', function (d) {
        return d.source.y;
      })
      .attr('x2', function (d) {
        return d.target.x;
      })
      .attr('y2', function (d) {
        return d.target.y;
      });

    self.nodeSelection
      .attr('cx', function (d) {
        return d.x;
      })
      .attr('cy', function (d) {
        return d.y;
      });

    self.labelSelection
      .attr('x', function (d) {
        return d.x;
      })
      .attr('y', function (d) {
        return d.y;
      });
  });

  this._applyVisualState();
};

StoragesForceGraph.prototype._measure = function _measure() {
  var rect = this.mountEl.getBoundingClientRect();
  this.width = rect.width;
  this.height = rect.height;
  if (this.width < 10) {
    this.width = 600;
  }
  if (this.height < 10) {
    this.height = 400;
  }
};

StoragesForceGraph.prototype._bindResize = function _bindResize() {
  var self = this;
  if (typeof ResizeObserver === 'undefined') {
    return;
  }
  this.resizeObserver = new ResizeObserver(function () {
    self._measure();
    if (self.simulation !== null) {
      self.simulation.force('center', forceCenter(self.width / 2, self.height / 2));
      self.simulation.alpha(0.35).restart();
    }
  });
  this.resizeObserver.observe(this.mountEl);
};

StoragesForceGraph.prototype._nodeMatchesFilter = function _nodeMatchesFilter(node) {
  if (node.type === 'root') {
    if (this.filterQuery === '') {
      return true;
    }
    var kids = false;
    var i = 0;
    for (i = 0; i < this.links.length; i = i + 1) {
      var link = this.links[i];
      var sourceId = link.source;
      if (typeof sourceId === 'object' && sourceId !== null) {
        sourceId = sourceId.id;
      }
      if (sourceId !== 'root') {
        continue;
      }
      var targetId = link.target;
      if (typeof targetId === 'object' && targetId !== null) {
        targetId = targetId.id;
      }
      var tNode = null;
      var t = 0;
      for (t = 0; t < this.nodes.length; t = t + 1) {
        if (this.nodes[t].id === targetId) {
          tNode = this.nodes[t];
          break;
        }
      }
      if (tNode !== null && this._nodeMatchesFilterInner(tNode)) {
        kids = true;
        break;
      }
    }
    return kids;
  }
  return this._nodeMatchesFilterInner(node);
};

StoragesForceGraph.prototype._nodeMatchesFilterInner = function _nodeMatchesFilterInner(node) {
  if (this.filterQuery === '') {
    return true;
  }
  var text = normalizeFilter(node.filter);
  if (text.indexOf(this.filterQuery) !== -1) {
    return true;
  }
  text = normalizeFilter(node.label);
  if (text.indexOf(this.filterQuery) !== -1) {
    return true;
  }
  return false;
};

StoragesForceGraph.prototype._neighborSet = function _neighborSet(centerId) {
  var set = {};
  var i = 0;
  if (centerId === '') {
    return set;
  }
  set[centerId] = true;
  for (i = 0; i < this.links.length; i = i + 1) {
    var link = this.links[i];
    var sid = link.source;
    var tid = link.target;
    if (typeof sid === 'object' && sid !== null) {
      sid = sid.id;
    }
    if (typeof tid === 'object' && tid !== null) {
      tid = tid.id;
    }
    if (sid === centerId) {
      set[tid] = true;
    }
    if (tid === centerId) {
      set[sid] = true;
    }
  }
  return set;
};

StoragesForceGraph.prototype._applyVisualState = function _applyVisualState() {
  if (this.nodeSelection === null) {
    return;
  }
  var self = this;
  var focusId = this.hoveredId;
  var neighbors = this._neighborSet(focusId);
  var hasFocus = focusId !== '';

  this.nodeSelection
    .attr('opacity', function (d) {
      if (!self._nodeMatchesFilter(d)) {
        return 0.12;
      }
      if (!hasFocus) {
        return 1;
      }
      if (neighbors[d.id]) {
        return 1;
      }
      return 0.22;
    })
    .attr('stroke-width', function (d) {
      if (hasFocus && d.id === focusId) {
        return 2.5;
      }
      return 1.5;
    });

  this.labelSelection.attr('opacity', function (d) {
    if (!self._nodeMatchesFilter(d)) {
      return 0.08;
    }
    if (!hasFocus) {
      if (d.type === 'section') {
        return 0.55;
      }
      return 0.92;
    }
    if (neighbors[d.id]) {
      return 1;
    }
    return 0.15;
  });

  this.linkSelection
    .attr('stroke-opacity', function (d) {
      var sid = d.source;
      var tid = d.target;
      if (typeof sid === 'object' && sid !== null) {
        sid = sid.id;
      }
      if (typeof tid === 'object' && tid !== null) {
        tid = tid.id;
      }
      if (!hasFocus) {
        if (self.filterQuery !== '') {
          var sourceNode = null;
          var targetNode = null;
          var n = 0;
          for (n = 0; n < self.nodes.length; n = n + 1) {
            if (self.nodes[n].id === sid) {
              sourceNode = self.nodes[n];
            }
            if (self.nodes[n].id === tid) {
              targetNode = self.nodes[n];
            }
          }
          if (sourceNode !== null && !self._nodeMatchesFilter(sourceNode)) {
            return 0.04;
          }
          if (targetNode !== null && !self._nodeMatchesFilter(targetNode)) {
            return 0.04;
          }
        }
        return 0.5;
      }
      if (neighbors[sid] && neighbors[tid]) {
        return 0.85;
      }
      return 0.06;
    })
    .attr('stroke-width', function (d) {
      var sid = d.source;
      var tid = d.target;
      if (typeof sid === 'object' && sid !== null) {
        sid = sid.id;
      }
      if (typeof tid === 'object' && tid !== null) {
        tid = tid.id;
      }
      if (hasFocus && neighbors[sid] && neighbors[tid]) {
        return 1.8;
      }
      return 1.1;
    });
};

function ensureInstance(mountEl) {
  var existing = instancesByMount.get(mountEl);
  if (existing) {
    return existing;
  }
  var payload = parsePayload(mountEl);
  if (payload === null) {
    return null;
  }
  var instance = new StoragesForceGraph(mountEl, payload);
  instancesByMount.set(mountEl, instance);
  return instance;
}

function mountStoragesForceGraph(mountEl) {
  if (mountEl === null) {
    return null;
  }
  var instance = ensureInstance(mountEl);
  if (instance !== null) {
    instance._measure();
    if (instance.simulation !== null) {
      instance.simulation.alpha(0.5).restart();
    }
  }
  return instance;
}

function setStoragesForceGraphFilter(mountEl, query) {
  var instance = instancesByMount.get(mountEl);
  if (instance === null || instance === undefined) {
    instance = ensureInstance(mountEl);
  }
  if (instance === null) {
    return;
  }
  instance.setFilter(query);
}

window.acmsStoragesForceGraph = {
  mount: mountStoragesForceGraph,
  setFilter: setStoragesForceGraphFilter,
  destroy: function destroy(mountEl) {
    var instance = instancesByMount.get(mountEl);
    if (instance) {
      instance.destroy();
    }
  },
};

document.dispatchEvent(new CustomEvent('acms-storages-force-graph-ready'));