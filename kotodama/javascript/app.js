let currentCategory = '';
let currentGenres = [];
let currentSearchTerm = '';
let currentSort = 'default'; 
let currentSearchTarget = ''; 

const initialCategory = document.body.dataset.initialCategory || '';
currentCategory = initialCategory;

loadContent(currentCategory, [], 1, '', currentSort, '');

const sidebar = document.querySelector('.sidebar');
if (sidebar) {
    sidebar.addEventListener('click', function(event) {

        if (event.target.classList.contains('category-link')) {
            event.preventDefault(); 
            currentCategory = event.target.dataset.category;
            
            currentSearchTerm = '';
            currentGenres = [];
            currentSearchTarget = ''; 
            
            const searchInput = document.getElementById('search-input');
            if(searchInput) searchInput.value = '';

            loadContent(currentCategory, [], 1, '', currentSort, ''); 
        }

        const header = event.target.closest('.sub-category-title');
        
        if (header) {
            header.classList.toggle('open');
            const list = header.nextElementSibling;
            if (list && list.classList.contains('genre-list')) {
                list.classList.toggle('open');
            }
        }
    });
}
const genreContainer = document.getElementById('genre-container');
if (genreContainer) {
    genreContainer.addEventListener('change', function(event) {
        if (event.target.classList.contains('genre-checkbox')) {
            const checkedBoxes = genreContainer.querySelectorAll('input[type=checkbox]:checked');
            let genreIDs = [];
            checkedBoxes.forEach(function(checkbox) {
                genreIDs.push(checkbox.value);
            });
            currentGenres = genreIDs;

            loadContent(currentCategory, currentGenres, 1, currentSearchTerm, currentSort, currentSearchTarget); 
        }
    });
}

const paginationContainer = document.getElementById('pagination-container');
if (paginationContainer) {
    paginationContainer.addEventListener('click', function(event) {
        if (event.target.tagName === 'A' && event.target.dataset.page) {
            event.preventDefault(); 
            const newPage = event.target.dataset.page;

            loadContent(currentCategory, currentGenres, newPage, currentSearchTerm, currentSort, currentSearchTarget);
        }
    });
}


const searchForm = document.getElementById('search-form');
if (searchForm) {
    searchForm.addEventListener('submit', function(event) {
        event.preventDefault(); 
        
        const inputEl = document.getElementById('search-input');
        const targetEl = document.getElementById('search-target'); 
        
        currentSearchTerm = inputEl ? inputEl.value : '';
        currentSearchTarget = targetEl ? targetEl.value : ''; 

        loadContent(currentCategory, currentGenres, 1, currentSearchTerm, currentSort, currentSearchTarget);
    });
}

const sortSelect = document.getElementById('sort-by-select');
if (sortSelect) {
    sortSelect.addEventListener('change', function(event) {
        currentSort = event.target.value;
    

        loadContent(currentCategory, currentGenres, 1, currentSearchTerm, currentSort, currentSearchTarget);
    });
}


async function loadContent(category, genreIDs, page = 1, searchTerm = '', sort = 'default', target = '') {
    

    currentCategory = category;
    currentGenres = genreIDs;
    currentSearchTerm = searchTerm;
    currentSort = sort; 
    currentSearchTarget = target; 
    
    const productContainer = document.getElementById('product-list-container');
    const genreContainerEl = document.getElementById('genre-container'); 
    const paginationContainerEl = document.getElementById('pagination-container'); 
    const resultsCountContainer = document.getElementById('results-count-container');
    
    if (productContainer) {
        productContainer.innerHTML = '<p>Loading...</p>';
    }
    if (resultsCountContainer) {
        resultsCountContainer.innerHTML = '';
    }

    let url = `ajax_get_content.php?category=${encodeURIComponent(category)}`;
    
    genreIDs.forEach(function(id) {
        url += `&genre[]=${encodeURIComponent(id)}`;
    });
    
    url += `&page=${encodeURIComponent(page)}`;
    url += `&search=${encodeURIComponent(searchTerm)}`;
    url += `&target=${encodeURIComponent(target)}`; // <--- ADDED: Send target to PHP
    url += `&sort=${encodeURIComponent(sort)}`;

    try {
        const response = await fetch(url);
        if (!response.ok) throw new Error('Network response was not ok');
        const data = await response.json();
        
        if (data.error) {
            console.error('Server-side error:', data.error);
            if (productContainer) productContainer.innerHTML = `<p>Error: ${data.error}</p>`;
            return; 
        }


        if (genreContainerEl) genreContainerEl.innerHTML = data.sidebar_html;
        if (productContainer) productContainer.innerHTML = data.products_html;
        if (paginationContainerEl) paginationContainerEl.innerHTML = data.pagination_html;
        

        if (resultsCountContainer) {
            const totalBooks = parseInt(data.total_books);
            const limit = parseInt(data.limit);
            const currentPage = parseInt(page);

            if (totalBooks > 0) {
                const startItem = ((currentPage - 1) * limit) + 1;
                const endItem = Math.min(currentPage * limit, totalBooks);
                resultsCountContainer.innerHTML = `<strong>${startItem}-${endItem}</strong> / ${totalBooks} 冊を表示中`;
            } else {
                resultsCountContainer.innerHTML = `<strong>0</strong> 冊の本が見つかりました`;
            }
        }

    } catch (error) {
        console.error('Error fetching content:', error);
        if (productContainer) productContainer.innerHTML = '<p>Error loading content.</p>';
    }
}

document.addEventListener('click', function(event) {
    const favoriteBtn = event.target.closest('.favorite-btn');
    if (favoriteBtn) {
        event.preventDefault();
        event.stopPropagation();
        const favoriteUrl = favoriteBtn.dataset.favoriteUrl;
        if (favoriteUrl) {
            window.location.href = favoriteUrl;
        }
    }
});