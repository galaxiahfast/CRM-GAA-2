open: false,
timer: null,
style: '',
up: true,
// El globo sale hacia el lado con más espacio y su piquito apunta a la celda marcada con data-balloon-anchor
show(row) {
    clearTimeout(this.timer);
    const r = row.getBoundingClientRect();
    const cell = (row.querySelector('[data-balloon-anchor]') || row).getBoundingClientRect();
    const middle = cell.left + cell.width / 2;
    const width = Math.min(360, window.innerWidth - 40);
    const left = Math.max(20, Math.min(middle - width / 2, window.innerWidth - width - 20));
    const tip = Math.max(30, Math.min(middle - left, width - 30));
    this.up = r.top > window.innerHeight - r.bottom;
    this.style = `left:${left}px;width:${width}px;--tip:${tip}px;` + (this.up ? `bottom:${window.innerHeight - r.top - 15}px;` : `top:${r.bottom - 15}px;`);
    this.open = true;
},
hide() {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.open = false, 150);
},
close() {
    clearTimeout(this.timer);
    this.open = false;
},
