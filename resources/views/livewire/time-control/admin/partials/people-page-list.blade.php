get pageList() {
    const keep = new Set([0, this.pages - 1, this.page - 1, this.page, this.page + 1]);
    if (this.page <= 2) [0, 1, 2].forEach(i => keep.add(i));
    if (this.page >= this.pages - 3) [this.pages - 3, this.pages - 2, this.pages - 1].forEach(i => keep.add(i));
    const shown = [...keep].filter(i => i >= 0 && i < this.pages).sort((x, y) => x - y);
    const list = [];
    shown.forEach((i, k) => { if (k > 0 && i > shown[k - 1] + 1) list.push(-1 - k); list.push(i); });
    return list;
},
