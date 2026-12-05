open: false,
timer: null,
style: '',
up: true,
// El globo sale hacia el lado con más espacio y su piquito apunta a la celda marcada con data-balloon-anchor
show(row, event) {
    clearTimeout(this.timer);
    // Solo hay un globo a la vez: el anterior se quita al instante para que no se encimen
    if (window.closeRowBalloon) window.closeRowBalloon();
    window.closeRowBalloon = () => this.close();
    // Con el ratón, sale junto al puntero (donde se pida); con el teclado, junto a la celda
    if (event && event.clientY !== undefined) {
        this.move(event);
        this.open = true;
        return;
    }
    const r = row.getBoundingClientRect();
    const cell = (row.querySelector('[data-balloon-anchor]') || row).getBoundingClientRect();
    const middle = cell.left + cell.width / 2;
    const width = Math.min(this.maxWidth || 360, window.innerWidth - 40);
    const left = Math.max(20, Math.min(middle - width / 2, window.innerWidth - width - 20));
    const tip = Math.max(30, Math.min(middle - left, width - 30));
    this.up = r.top > window.innerHeight - r.bottom;
    this.style = `left:${left}px;width:${width}px;--tip:${tip}px;` + (this.up ? `bottom:${window.innerHeight - r.top - 15}px;` : `top:${r.bottom - 15}px;`);
    this.open = true;
},
move(event) {
    const width = Math.min(this.maxWidth || 360, window.innerWidth - 40);
    const left = Math.max(20, Math.min(event.clientX - width / 2, window.innerWidth - width - 20));
    const tip = Math.max(30, Math.min(event.clientX - left, width - 30));
    // Debajo del puntero; arriba solo cuando abajo ya no cabe
    this.up = window.innerHeight - event.clientY < 300 && event.clientY > window.innerHeight - event.clientY;
    this.style = `left:${left}px;width:${width}px;--tip:${tip}px;` + (this.up ? `bottom:${window.innerHeight - event.clientY + 20}px;` : `top:${event.clientY + 20}px;`);
},
hide() {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.open = false, 150);
},
close() {
    clearTimeout(this.timer);
    this.open = false;
},
