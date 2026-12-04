declare module 'elkjs/lib/elk.bundled.js' {
    import type { ELK, ElkLayoutArguments } from 'elkjs/lib/elk-api';

    export default class ELKBundled implements ELK {
        constructor(args?: ElkLayoutArguments & { algorithms?: string[] });
        layout: ELK['layout'];
        knownLayoutAlgorithms: ELK['knownLayoutAlgorithms'];
        knownLayoutOptions: ELK['knownLayoutOptions'];
        knownLayoutCategories: ELK['knownLayoutCategories'];
        terminateWorker: ELK['terminateWorker'];
    }
}
