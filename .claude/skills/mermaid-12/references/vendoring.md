# Vendoring Mermaid into CourseForge (procedure, checks, 12.3 -> 12.4 facts)

Checked 2026-11-30 with `npm pack mermaid@12.3.0` and `@12.4.0`.

## What is vendored

```
assets/vendor/mermaid/
  mermaid.esm.min.mjs                 <- dist/mermaid.esm.min.mjs
  chunks/mermaid.esm.min/*.mjs        <- dist/chunks/mermaid.esm.min/*.mjs  (NOT the *.map files)
```

The relative layout must stay exactly as in `dist/`: the entry imports
`./chunks/mermaid.esm.min/chunk-XXXX.mjs`, chunks import `./other.mjs`.
Source URL for a single file, if needed:
`https://unpkg.com/mermaid@<v>/dist/<same path>`; the listing as JSON
(path, size, sha256 integrity of every file - verified working 2026-11-30):
`https://unpkg.com/mermaid@<v>/dist/?meta`. The human browse URL now redirects
to `https://app.unpkg.com/mermaid@<v>/files/dist/chunks/mermaid.esm.min`. The
npm tarball is simpler and is what was used.

Other `dist/` builds and why they are not used:

| File | What | Why not |
|---|---|---|
| `mermaid.min.js` / `mermaid.js` | IIFE, everything inlined (ELK too) | 5.54 MB (12.3), 5.76 MB (12.4) on every first diagram |
| `mermaid.esm.mjs` + `chunks/mermaid.esm/` | unminified ES build | ~2x size, no benefit |
| `mermaid.core.mjs` + `chunks/mermaid.core/` | ES build with **bare specifiers** to its npm deps (d3, dagre, ...) | needs a bundler or a huge import map |
| `@mermaid-js/tiny` | IIFE without ELK, mindmap, architecture, KaTeX | drops diagram types authors use |

## 12.3.0 -> 12.4.0 (measured)

| | 12.3.0 (was vendored) | 12.4.0 (vendored now) |
|---|---|---|
| chunk `.mjs` files | 105 | 108 |
| `.map` files beside them (not vendored) | 105 | 108 |
| entry `mermaid.esm.min.mjs` | 30 936 B | 31 088 B |
| entry + chunks total | 5 435 568 B | 5 648 012 B (5.39 MB) |
| non-relative import specifiers | 0 | 0 |
| files with `sourceMappingURL` comment | 0 | 0 |
| core = entry + static import closure | 19 files, 728 KB / 191 KB gzip | 19 files, 737 KB / 194 KB gzip |
| flowchart adds (flowDiagram closure) | 68 KB / 22 KB gz | 69 KB / 23 KB gz |
| dagre layout adds | 90 KB / 33 KB gz | 90 KB / 33 KB gz |
| sequence adds | 118 KB / 32 KB gz | 118 KB / 32 KB gz |
| ELK adds | 1639 KB / 517 KB gz | 1641 KB / 518 KB gz |
| cose-bilkent (mindmap) adds | - | 541 KB / 169 KB gz |
| new `grid` layout chunk adds | - | 185 KB / 64 KB gz |
| new `layered` layout (`render-*.mjs`) adds | - | 117 KB / 48 KB gz |
| KaTeX (labels with `$$`) | | 267 KB / 77 KB gz |
| registered layout names | elk(+6 variants), dagre, swimlane, cose-bilkent | + **grid**, **layered** |

Per-diagram numbers are each chunk's static closure *minus the core*; two of
them loaded together share chunks, so do not simply add them. Measured with
`scripts/check-dist.mjs` (gzip level 9).

Name diff (base names with the hash stripped): the only new kinds of file are
`grid-*` and `render-*` plus one more shared `chunk-*` (47 -> 48). 47 files kept
their exact names; 58 names disappeared and 61 appeared, because a content hash
changes whenever anything inside (or a dependency's hash) changes.

Unchanged names (47): architecture-LC7QOZUM-5NGVVLDI, bpmnIcons-YJSSVMIT,
chunk-4J7XMMR5, chunk-5LJW3EUZ, chunk-6GTQGJNM, chunk-A3LLD7C6, chunk-CG7VIXT6,
chunk-CPAW7BRR, chunk-EKDPPX6U, chunk-ETFDQZFQ, chunk-FB4HB4A2, chunk-FCGY7WDG,
chunk-G35KUZXD, chunk-H3Y7VZGV, chunk-IJTDMCXQ, chunk-JENJ2NYI, chunk-MWUZ53VY,
chunk-N3CUNPOK, chunk-NXZFCOWJ, chunk-OO6OXEJO, chunk-OWKPCAA4, chunk-PHMQW7SG,
chunk-PNVTB6QF, chunk-QQ4VTD2Z, chunk-QQEUQRS4, chunk-S2SV4DS7, chunk-SQB72GJH,
chunk-V3YWWTDH, chunk-VHEAKMU3, chunk-XU3RQ3PZ, chunk-ZJBQKVUR,
cose-bilkent-U4P6ZWTA, cynefin-SQZ4V6AE-EBUGBJB2, eventmodeling-QR7CT3BE-GD4POLK5,
gitGraph-S4SDYQ5E-BX3VVCOW, info-5BNCTR6C-ODGUMPAX, katex-HEAVHIDR,
packet-FDJJNMMN-G7IL4JUV, pie-BMGGJ4DP-PPLMLEAI, radar-4MYH26CV-J7F73TLN,
railroad-UC74YYTJ-NDW2JIG3, railroad-abnf-63ZTAFXO-CNIYIKXO,
railroad-ebnf-WVTJNEEQ-DSHHJI4S, railroad-peg-W4VBZIEU-7RBE7FRH,
treeView-OWB7PY5U-RUKUIZU4, treemap-B4MHVWJL-DHMOZ63S, wardley-ZOP5H4X3-LCQ4757O
(all `.mjs`).

Removed with 12.3.0 (58): abnfDiagram-7WIW2FYK, architectureDiagram-K7MV6ERW,
blockDiagram-O3Z2S55I, c4Diagram-7J26TYSL, chunk-3DCBE5TA, chunk-3NO356PZ,
chunk-767MNKTJ, chunk-AD2K7U72, chunk-AEP47HME, chunk-C7QCCU7L, chunk-DJPHBUKM,
chunk-EB7S5WDG, chunk-FRYFDGAD, chunk-KNGDTZMA, chunk-NYALJP3A, chunk-Q7AU6FSL,
chunk-SVHOGJPR, chunk-UCIVM6JH, chunk-UGEUIIAL, chunk-VLFMOWSA, chunk-XWQP5P3V,
chunk-Z2IEFKAF, classDiagram-v2-OX5G5VGB, cynefinDiagram-IQ4ZJOH3,
dagre-75NMZP4T, diagram-5EDX5UH3, diagram-733GHHTT, diagram-A5NIFI4L,
diagram-G5JTDQRA, diagram-KC4HS2L5, diagram-LXLKFC5Q, ebnfDiagram-R2OZYWV5,
elk-VW7CPVO3, erDiagram-EZESABAN, flowDiagram-MIYXRJYK, ganttDiagram-KOIEMFUK,
gitGraphDiagram-A2SMY64T, infoDiagram-CVPKPPGR, ishikawaDiagram-EMHLID2X,
journeyDiagram-34ETIHJA, kanban-definition-3VVCP34E, mindmap-definition-QGXWIBFW,
pegDiagram-TMXEBKVO, pieDiagram-A4ONI7YG, quadrantDiagram-SUBAGY5T,
railroadDiagram-LDGO7TFH, requirementDiagram-AGPKMLJZ, sankeyDiagram-BSWYR3MM,
sequenceDiagram-7K4MKO6P, sizeCapture-56ELNSSC, stateDiagram-v2-7EDNTZT3,
swimlanes-VL4ZZWC5, swimlanesDiagram-6D5TTVIN, timeline-definition-RSFCTRKZ,
usecaseDiagram-KXV27WTT, vennDiagram-WTUZ5ZZJ, wardleyDiagram-KARA5GED,
xychartDiagram-IFGWRUGB.

Added with 12.4.0 (61): abnfDiagram-OYRQHF75, architectureDiagram-IL7IU62B,
blockDiagram-3D66Y6MK, c4Diagram-GBHN4UT3, chunk-3A3SYRXV, chunk-3UAVOGSN,
chunk-4ALDSGUH, chunk-CBDDXUFN, chunk-CQYJW6SN, chunk-DLH2IEIQ, chunk-E7JTVMZO,
chunk-ELN4OFEY, chunk-FAPANIXW, chunk-FM3EP27M, chunk-I3TGAWCN, chunk-J3HIBH47,
chunk-JMS3MFCX, chunk-MTL3NAOM, chunk-N6HA57SN, chunk-OI4SXON4, chunk-PJ2FCULI,
chunk-QMVAV2W2, chunk-QW6KHEEF, classDiagram-v2-XHAMKRTB, cynefinDiagram-A5AHSZAT,
dagre-HYZIYJDO, diagram-7BMM23EV, diagram-CQARW2MQ, diagram-F7IKVJMA,
diagram-GNU3MSUX, diagram-SAZH5X32, diagram-T67PE4JN, ebnfDiagram-2KVDB23Z,
elk-QQWTBHY4, erDiagram-5G4C6EIP, flowDiagram-4QOZ4V4F, ganttDiagram-GN364HNL,
gitGraphDiagram-QG6JBAR7, **grid-W32CYDBB**, infoDiagram-WWP5TZNB,
ishikawaDiagram-2ZXUGCYK, journeyDiagram-2SUPLQBY, kanban-definition-SELDEDH5,
mindmap-definition-2D7YT2ZJ, pegDiagram-2TYRA25R, pieDiagram-PMG6VW6Z,
quadrantDiagram-QNHY3IBA, railroadDiagram-RJA7THFB, **render-PW5OJKYG**,
requirementDiagram-YMORLZYA, sankeyDiagram-JEI7VBZA, sequenceDiagram-DCJAD4SQ,
sizeCapture-3Z6Q2IQQ, stateDiagram-v2-K6JOPELF, swimlanes-DU5IQERN,
swimlanesDiagram-6YBVOTGR, timeline-definition-TF7M6UJW, usecaseDiagram-ZLFVPL4F,
vennDiagram-NNVOKFJ7, wardleyDiagram-C5LJ6XWG, xychartDiagram-4O3Y5BC3.

On 2026-11-30 the vendored directory was confirmed byte-identical to the 12.4.0
tarball (108 chunk files + entry, `cmp` on each).

The sourceMappingURL note in VENDOR.md ("removed from every file under
`mermaid/`") is historical: the 12.3.0 and 12.4.0 published `.mjs` files carry
no such comment at all (the `.map` files exist but nothing references them).
Keep checking - a future build may add them back.

## Procedure (Git Bash on this machine; PowerShell equivalents are trivial)

Do this in the session scratchpad, never inside the project, and never run
anything from inside the unpacked package (treat it as untrusted data).

```bash
V=12.4.0                                  # the version to vendor
W=<scratchpad>/mermaid-$V && mkdir -p "$W" && cd "$W"
npm view mermaid dist-tags                # confirm $V is `latest`
npm pack mermaid@$V && tar xzf mermaid-$V.tgz
node <project>/.claude/skills/mermaid-12/scripts/check-dist.mjs "$W/package/dist"
#   expect: non-relative import specifiers: 0
#           files with a sourceMappingURL comment: 0
#           version string in infoDiagram chunk: $V
#           layout loaders registered ...: elk, dagre, swimlane, grid, layered, cose-bilkent

# compare with what is vendored now
diff <(ls <project>/assets/vendor/mermaid/chunks/mermaid.esm.min | sort) \
     <(ls "$W/package/dist/chunks/mermaid.esm.min" | grep '\.mjs$' | sort)

# replace (the whole directory - stale hashed chunks must go)
rm -rf <project>/assets/vendor/mermaid/chunks/mermaid.esm.min
mkdir -p <project>/assets/vendor/mermaid/chunks/mermaid.esm.min
cp "$W"/package/dist/chunks/mermaid.esm.min/*.mjs <project>/assets/vendor/mermaid/chunks/mermaid.esm.min/
cp "$W"/package/dist/mermaid.esm.min.mjs <project>/assets/vendor/mermaid/

# if check-dist reported sourceMappingURL comments, strip the trailing line:
#   sed -i '/^\/\/# sourceMappingURL=/d' <file>   (on each reported file)

node <project>/.claude/skills/mermaid-12/scripts/check-dist.mjs <project>/assets/vendor/mermaid
```

Then the browser check:

```bash
cp <project>/.claude/skills/mermaid-12/scripts/render-check.html <scratchpad>/mm-test/
node <project>/.claude/skills/mermaid-12/scripts/serve.mjs <project>/assets/vendor <scratchpad>/mm-test 8765
# open http://127.0.0.1:8765/render-check.html and ...?pin=scoped in the Browser pane,
# read document.getElementById('log').textContent
```

Expected on 12.4.0 (2026-11-30): every case `OK` except `broken` (parse
error); `flowchart` fetches `flowDiagram-*` + `dagre-*`; `elk` fetches
`elk-*`; `layered` fetches `render-*`; `grid` fetches `grid-*`; `katexLabel`
shows `math raw/clean=1/0`; `xss` shows `img=1 onerror=false js-url=false`;
with `?pin=scoped`, mindmap also fetches `cose-bilkent-*` and swimlane
`swimlanes-*`. Windows Firewall Control may ask once to allow `node`
listening on 127.0.0.1.

Finally: update `assets/vendor/VENDOR.md` (table row with version and file
count, the prose about sizes), the size remarks in the header comment of
`assets/js/core/diagrams.js` if they moved noticeably, and this skill.

## Things that would break the vendored build - check each update

1. A bare specifier or `https://` import in any chunk (`check-dist` prints it).
   The ES build has had none so far; the `core` build is all bare specifiers.
2. A new kind of asset beside the chunks (`.wasm`, `.css`, fonts). None in 12.x.
3. A chunk loaded by a URL built at runtime rather than by a literal
   `import("./x.mjs")` - would not be caught by the static walk; the browser
   check is what catches it (404 in the server log).
4. Mermaid starting to fetch from a CDN at runtime (e.g. icon packs: only if
   the integrator calls `registerIconPacks` with a URL loader - CourseForge
   does not).
