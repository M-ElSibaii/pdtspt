<x-app-layout>
    <div style="background-color: white;">
        <div class="container sm:max-w-full py-9">

            <h1>{{ Lg::pick('Conhecimento', 'Knowledge') }}</h1>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">

                <!-- Knowledge Containers -->

                <div class="border border-gray-200 rounded-lg p-4">
                    <div style="padding:60% 0 0 0;position:relative;">
                        <iframe src="https://player.vimeo.com/video/945506907?badge=0&amp;autopause=0&amp;player_id=0&amp;app_id=58479" frameborder="0" allow="autoplay; fullscreen; picture-in-picture; clipboard-write" style="position:absolute;top:0;left:0;width:100%;height:100%;" title="Workshop PDTs - PTBIM 2024">
                        </iframe>
                    </div>
                    <script src="https://player.vimeo.com/api/player.js"></script>
                    <a>Passaportes Digitais De Produtos E A Iniciativa PDTs.pt, Workshop Da 5ª Edição Do ptBIM 2024</a>
                    <p class="text-gray-500 text-sm mt-2">{{ Lg::pick('Data:', 'Date:') }} 09/05/2024</p>
                </div>

                <div class="border border-gray-200 rounded-lg p-4">
                    <a href="img/5ptBIMDPPPDTworkshop2024.pdf" download>
                        <img src="img/dpppdtsworkshopptbim5.png" alt="Publication Thumbnail" class="w-full h-auto rounded-lg">
                    </a>
                    <a href="img/5ptBIMDPPPDTworkshop2024.pdf" download class="text-xl font-semibold mt-4 block">A apresentação de Passaportes Digitais De Produtos E A Iniciativa PDTs.pt, Workshop Da 5ª Edição Do ptBIM 2024
                    </a>
                    <p class="text-gray-500 text-sm mt-2">{{ Lg::pick('Data:', 'Date:') }} 09/05/2024</p>
                </div>

                  <div class="border border-gray-200 rounded-lg p-4">
                    <a href="img/guia pdts.pdf" download>
                        <img src="img/guia pdts.png" alt="Publication Thumbnail" class="w-full h-auto rounded-lg">
                    </a>
                    <a href="img/guia pdts.pdf" download class="text-xl font-semibold mt-4 block">Guia de Criação de Modelos de Dados de Produto (PDTs) - Um Manual de Implementação Passo a Passo
                    </a>
                    <p class="text-gray-500 text-sm mt-2">{{ Lg::pick('Data:', 'Date:') }} 04/05/2026</p>
                </div>


                <!-- Add more knowledge containers as necessary -->

            </div>
        </div>
        <div class="container sm:max-w-full py-9">

            <h1>{{ Lg::pick('Publicações científicas', 'Scientific publications') }}</h1>
            <style>
                @media (max-width: 640px) {
                    .pub-row { flex-direction: column; align-items: flex-start; }
                    .pub-row > img { width: 140px !important; height: auto !important; margin: 0 0 12px 0 !important; }
                }
            </style>

            <div class="grid grid-cols-1 gap-6">
                <!-- Publication Containers -->

                   <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/ITCONpdtplatformjournalarticle.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://www.itcon.org/paper/2025/28" target="_blank" class="text-xl font-semibold block">
                            An Open And Standards-Compliant Platform For Product Data Templates In Digital Construction </a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, José Granja, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 01/05/2025</p>
                    </div>
                </div>


                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/Transformação digital na indústria da construção Capacitando a gestão de dados através de uma plataforma de modelos de dados de produtos.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://ebooks.uminho.pt/index.php/uminho/catalog/view/164/203/3287" target="_blank" class="text-xl font-semibold block">
                            Transformação digital na indústria da construção: Capacitando a gestão de dados através de uma plataforma de modelos de dados de produtos (PDT)</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, José Granja, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 09/05/2024</p>
                    </div>
                </div>


                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/Proposta de modelos de dados de produto para túneis ferroviários.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://ebooks.uminho.pt/index.php/uminho/catalog/view/164/203/3289" target="_blank" class="text-xl font-semibold block">
                            Proposta de modelos de dados de produto para túneis ferroviários</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, Débora Pinto, Luís Sanhudo, João Poças Martins, Hugo Patrício, José Granja, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 09/05/2024</p>
                    </div>
                </div>

                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/Nível de informação necessário para a circularidade dos materiais de construção no âmbito do projeto RecycleBIM.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://ebooks.uminho.pt/index.php/uminho/catalog/view/164/203/3305" target="_blank" class="text-xl font-semibold block">
                            Nível de informação necessário para a circularidade dos materiais de construção no âmbito do projeto RecycleBIM</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Artur Kuzminykh, Achushankar Anil, Vasco Vieira, Manuel Parente, José Granja, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 09/05/2024</p>
                    </div>
                </div>

                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/Towards Standardization of Data for Structural Concrete Product Data Templates.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://link.springer.com/chapter/10.1007/978-3-031-33211-1_24" target="_blank" class="text-xl font-semibold block">
                            Towards Standardization of Data for Structural Concrete: Product Data Templates</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, Renan Rocha Ribeiro, Ricardo Dias, José Rui Pinto, José Granja, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 11/06/2023</p>
                    </div>
                </div>

                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/Rumo à definição de Product Data Templates nacionais para aplicação generalizada em contexto BIM Esforços da CT197.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://repositorium.sdum.uminho.pt/bitstream/1822/82007/1/2022_Rumo-a-definicao-de-Product-Data-Templates.pdf" target="_blank" class="text-xl font-semibold block">
                            Rumo à definição de Product Data Templates nacionais para aplicação generalizada em contexto BIM: Esforços da CT197</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, José Granja, Renan Rocha Ribeiro, Pedro Meda, Ricardo Pontes Resende, João dos Santos, Pedro Lucas Martins, António Aguiar Costa, João Poças Martins, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 04/05/2022</p>
                    </div>
                </div>

                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/Towards efficient BIM use of geotechnical data from geotechnical investigations.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://www.itcon.org/papers/2022_19-ITcon-ElSibaii.pdf" target="_blank" class="text-xl font-semibold block">
                            Towards efficient BIM use of geotechnical data from geotechnical investigations</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, José Granja, Luis Bidarra, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 04/04/2022</p>
                    </div>
                </div>

                <div class="pub-row border border-gray-200 rounded-lg p-4 flex items-center">
                    <img src="img/RUMO À MODELAÇÃO EFICIENTE DE PARÂMETROS GEOTÉCNICOS EM BIM.png" alt="Publication Thumbnail" class="mr-4 rounded-lg" style="width: 200px; height: 200px;">
                    <div>
                        <a href="https://repositorium.sdum.uminho.pt/bitstream/1822/70621/1/%5b76%5d.pdf" target="_blank" class="text-xl font-semibold block">
                            Rumo À Modelação Eficiente De Parâmetros Geotécnicos Em BIM</a>
                        <p><strong>{{ Lg::pick('Autores:', 'Authors:') }}</strong> Mohamad El Sibaii, Cátia Marques, Luis Bidarra, Miguel Azenha</p>
                        <p class="text-gray-500 text-sm">{{ Lg::pick('Data:', 'Date:') }} 26/11/2020</p>
                    </div>
                </div>
                <!-- Add more publication containers as necessary -->
            </div>
        </div>
    </div>
</x-app-layout>