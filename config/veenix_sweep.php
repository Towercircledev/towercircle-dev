<?php

/*
 | Veenix clinic sweep (php artisan vx:sweep <area>). Each area is a square around its centre, cut into
 | cells of cell_km; a cell that hits Google's result limit is split into four, down to min_cell_km.
 | Centres and radii are approximate city extents — widen radius_km if a run shows clinics at the edge.
 */
return [
    'min_cell_km' => 0.3,

    // Search term sets. "standard" covers dental and the specialities Veenix serves without the very broad
    // "clinic" (which pulls in pet, beauty and yoga places that cost a lookup each before being thrown away).
    'term_sets' => [
        'standard' => [
            'label' => 'Dental + multi-speciality (recommended)',
            'terms' => [
                'dental clinic', 'dentist', 'dental hospital', 'orthodontist',
                'multispeciality clinic', 'polyclinic', 'family clinic', 'nursing home',
                'skin clinic', 'gynaecology clinic', 'orthopaedic clinic', 'child clinic',
                'ENT clinic', 'eye clinic', 'physiotherapy clinic', 'diabetes clinic',
            ],
        ],
        'dental' => [
            'label' => 'Dental only (cheapest)',
            'terms' => ['dental clinic', 'dentist', 'dental hospital', 'orthodontist'],
        ],
        'wide' => [
            'label' => 'Everything incl. "clinic" (most places, most lookups)',
            'terms' => [
                'dental clinic', 'dentist', 'dental hospital', 'orthodontist',
                'multispeciality clinic', 'polyclinic', 'clinic', 'nursing home',
                'skin clinic', 'gynaecology clinic', 'orthopaedic clinic', 'child clinic',
                'ENT clinic', 'eye clinic', 'physiotherapy clinic', 'diabetes clinic',
            ],
        ],
    ],
    'default_term_set' => 'standard',

    // Google place types that count as a clinic we can sell to.
    'clinic_types' => [
        'dentist', 'dental_clinic', 'doctor', 'medical_clinic', 'hospital', 'general_hospital', 'skin_care_clinic',
        'physiotherapist', 'medical_center',
    ],

    // Main categories accepted as a clinic. A doctor's personal listing (primary type "doctor") only counts when its
    // name says it is a clinic/hospital/centre (see clinic_name_words), e.g. "Dr Deepthi's ENT Clinic".
    'clinic_primary_types' => [
        'dentist', 'dental_clinic', 'medical_clinic', 'hospital', 'general_hospital', 'skin_care_clinic',
        'physiotherapist', 'medical_center',
    ],
    'clinic_name_words' => ['clinic', 'dental', 'dentist', 'hospital', 'care', 'centre', 'center', 'health', 'polyclinic', 'nursing home', 'speciality', 'specialty', 'smile'],

    // Never leads: shops, labs and government facilities.
    'reject_types' => ['pharmacy', 'drugstore', 'medical_lab', 'veterinary_care', 'store', 'insurance_agency', 'school', 'university',
        'consultant', 'wellness_center', 'government_office', 'educational_institution', 'child_care_agency', 'beauty_salon',
        'massage_spa', 'spa', 'service', 'chiropractor', 'gym', 'hair_salon', 'beauty_salon'],
    'reject_name_words' => ['ayurved', 'homoeo', 'homeo', 'naturopathy', 'nature cure', 'unani', 'siddha', 'child development', 'autism', 'speech therapy', 'de-addiction', 'rehabilitation centre', 'yoga', 'salon', 'beauty parlour', 'spa ', 'gym', 'fitness', 'government', 'govt', 'phc', 'uphc', 'primary health centre', 'basti dawakhana', 'esi ', 'area hospital', 'district hospital', 'pharmacy', 'medical store', 'diagnostic', 'laboratory', 'lab ', 'scan', 'veterinary', 'pet '],

    // Known groups with their own central software: imported as Low priority, segment Chain.
    'chains' => ['vlcc', 'pristyn care', 'kaya ', 'oliva', 'clove dental', 'apollo', 'smiline', 'partha dental', 'sabka dentist', 'fms dental', 'dentistree', 'mydentist', 'aster', 'kims', 'yashoda', 'care hospital', 'rainbow', 'medicover', 'sunshine', 'continental', 'star hospital'],

    'areas' => [
        // Test run first: three localities, compare with the leads already in the CRM.
        'hyd-test' => ['name' => 'Hyderabad test (KPHB, Miyapur, Madhapur)', 'state' => 'telangana', 'city' => 'Hyderabad', 'wave' => 0, 'boxes' => [
            ['lat' => 17.4930, 'lng' => 78.3920, 'radius_km' => 1.5],
            ['lat' => 17.4960, 'lng' => 78.3570, 'radius_km' => 1.5],
            ['lat' => 17.4480, 'lng' => 78.3910, 'radius_km' => 1.5],
        ], 'cell_km' => 1.0],

        // Wave 1
        'hyderabad' => ['name' => 'Hyderabad & Secunderabad', 'state' => 'telangana', 'city' => 'Hyderabad', 'wave' => 1, 'lat' => 17.4000, 'lng' => 78.4700, 'radius_km' => 22, 'cell_km' => 1.5],

        // Wave 2 – Telangana towns
        'warangal' => ['name' => 'Warangal & Hanamkonda', 'state' => 'telangana', 'city' => 'Warangal', 'wave' => 2, 'lat' => 17.9850, 'lng' => 79.5700, 'radius_km' => 8, 'cell_km' => 2],
        'karimnagar' => ['name' => 'Karimnagar', 'state' => 'telangana', 'city' => 'Karimnagar', 'wave' => 2, 'lat' => 18.4386, 'lng' => 79.1288, 'radius_km' => 6, 'cell_km' => 2],
        'nizamabad' => ['name' => 'Nizamabad', 'state' => 'telangana', 'city' => 'Nizamabad', 'wave' => 2, 'lat' => 18.6725, 'lng' => 78.0941, 'radius_km' => 6, 'cell_km' => 2],
        'khammam' => ['name' => 'Khammam', 'state' => 'telangana', 'city' => 'Khammam', 'wave' => 2, 'lat' => 17.2473, 'lng' => 80.1514, 'radius_km' => 6, 'cell_km' => 2],
        'mahbubnagar' => ['name' => 'Mahbubnagar', 'state' => 'telangana', 'city' => 'Mahbubnagar', 'wave' => 2, 'lat' => 16.7488, 'lng' => 77.9855, 'radius_km' => 5, 'cell_km' => 2],
        'nalgonda' => ['name' => 'Nalgonda', 'state' => 'telangana', 'city' => 'Nalgonda', 'wave' => 2, 'lat' => 17.0575, 'lng' => 79.2684, 'radius_km' => 5, 'cell_km' => 2],
        'adilabad' => ['name' => 'Adilabad', 'state' => 'telangana', 'city' => 'Adilabad', 'wave' => 2, 'lat' => 19.6641, 'lng' => 78.5320, 'radius_km' => 4, 'cell_km' => 2],
        'siddipet' => ['name' => 'Siddipet', 'state' => 'telangana', 'city' => 'Siddipet', 'wave' => 2, 'lat' => 18.1018, 'lng' => 78.8520, 'radius_km' => 4, 'cell_km' => 2],
        'suryapet' => ['name' => 'Suryapet', 'state' => 'telangana', 'city' => 'Suryapet', 'wave' => 2, 'lat' => 17.1405, 'lng' => 79.6236, 'radius_km' => 4, 'cell_km' => 2],
        'mancherial' => ['name' => 'Mancherial', 'state' => 'telangana', 'city' => 'Mancherial', 'wave' => 2, 'lat' => 18.8756, 'lng' => 79.4447, 'radius_km' => 4, 'cell_km' => 2],
        'ramagundam' => ['name' => 'Ramagundam & Godavarikhani', 'state' => 'telangana', 'city' => 'Ramagundam', 'wave' => 2, 'lat' => 18.7600, 'lng' => 79.4800, 'radius_km' => 5, 'cell_km' => 2],
        'miryalaguda' => ['name' => 'Miryalaguda', 'state' => 'telangana', 'city' => 'Miryalaguda', 'wave' => 2, 'lat' => 16.8722, 'lng' => 79.5625, 'radius_km' => 4, 'cell_km' => 2],
        'sangareddy' => ['name' => 'Sangareddy', 'state' => 'telangana', 'city' => 'Sangareddy', 'wave' => 2, 'lat' => 17.6140, 'lng' => 78.0816, 'radius_km' => 4, 'cell_km' => 2],
        'kamareddy' => ['name' => 'Kamareddy', 'state' => 'telangana', 'city' => 'Kamareddy', 'wave' => 2, 'lat' => 18.3205, 'lng' => 78.3370, 'radius_km' => 4, 'cell_km' => 2],
        'jagtial' => ['name' => 'Jagtial', 'state' => 'telangana', 'city' => 'Jagtial', 'wave' => 2, 'lat' => 18.7909, 'lng' => 78.9120, 'radius_km' => 4, 'cell_km' => 2],
        'nirmal' => ['name' => 'Nirmal', 'state' => 'telangana', 'city' => 'Nirmal', 'wave' => 2, 'lat' => 19.0960, 'lng' => 78.3440, 'radius_km' => 4, 'cell_km' => 2],
        'kothagudem' => ['name' => 'Kothagudem', 'state' => 'telangana', 'city' => 'Kothagudem', 'wave' => 2, 'lat' => 17.5500, 'lng' => 80.6190, 'radius_km' => 4, 'cell_km' => 2],
        'wanaparthy' => ['name' => 'Wanaparthy', 'state' => 'telangana', 'city' => 'Wanaparthy', 'wave' => 2, 'lat' => 16.3623, 'lng' => 78.0622, 'radius_km' => 3, 'cell_km' => 2],
        'vikarabad' => ['name' => 'Vikarabad', 'state' => 'telangana', 'city' => 'Vikarabad', 'wave' => 2, 'lat' => 17.3381, 'lng' => 77.9044, 'radius_km' => 3, 'cell_km' => 2],
        'bhongir' => ['name' => 'Bhongir', 'state' => 'telangana', 'city' => 'Bhongir', 'wave' => 2, 'lat' => 17.5100, 'lng' => 78.8890, 'radius_km' => 3, 'cell_km' => 2],

        // Wave 3 – Andhra Pradesh cities
        'visakhapatnam' => ['name' => 'Visakhapatnam', 'state' => 'andhra_pradesh', 'city' => 'Visakhapatnam', 'wave' => 3, 'lat' => 17.7300, 'lng' => 83.2800, 'radius_km' => 14, 'cell_km' => 2],
        'vijayawada' => ['name' => 'Vijayawada', 'state' => 'andhra_pradesh', 'city' => 'Vijayawada', 'wave' => 3, 'lat' => 16.5062, 'lng' => 80.6480, 'radius_km' => 10, 'cell_km' => 2],
        'guntur' => ['name' => 'Guntur', 'state' => 'andhra_pradesh', 'city' => 'Guntur', 'wave' => 3, 'lat' => 16.3067, 'lng' => 80.4365, 'radius_km' => 8, 'cell_km' => 2],
        'nellore' => ['name' => 'Nellore', 'state' => 'andhra_pradesh', 'city' => 'Nellore', 'wave' => 3, 'lat' => 14.4426, 'lng' => 79.9865, 'radius_km' => 7, 'cell_km' => 2],
        'tirupati' => ['name' => 'Tirupati', 'state' => 'andhra_pradesh', 'city' => 'Tirupati', 'wave' => 3, 'lat' => 13.6288, 'lng' => 79.4192, 'radius_km' => 7, 'cell_km' => 2],
        'kurnool' => ['name' => 'Kurnool', 'state' => 'andhra_pradesh', 'city' => 'Kurnool', 'wave' => 3, 'lat' => 15.8281, 'lng' => 78.0373, 'radius_km' => 6, 'cell_km' => 2],
        'rajahmundry' => ['name' => 'Rajahmundry', 'state' => 'andhra_pradesh', 'city' => 'Rajahmundry', 'wave' => 3, 'lat' => 17.0005, 'lng' => 81.8040, 'radius_km' => 6, 'cell_km' => 2],
        'kakinada' => ['name' => 'Kakinada', 'state' => 'andhra_pradesh', 'city' => 'Kakinada', 'wave' => 3, 'lat' => 16.9891, 'lng' => 82.2475, 'radius_km' => 6, 'cell_km' => 2],
        'kadapa' => ['name' => 'Kadapa', 'state' => 'andhra_pradesh', 'city' => 'Kadapa', 'wave' => 3, 'lat' => 14.4673, 'lng' => 78.8242, 'radius_km' => 5, 'cell_km' => 2],
        'anantapur' => ['name' => 'Anantapur', 'state' => 'andhra_pradesh', 'city' => 'Anantapur', 'wave' => 3, 'lat' => 14.6819, 'lng' => 77.6006, 'radius_km' => 5, 'cell_km' => 2],
        'eluru' => ['name' => 'Eluru', 'state' => 'andhra_pradesh', 'city' => 'Eluru', 'wave' => 3, 'lat' => 16.7107, 'lng' => 81.0952, 'radius_km' => 5, 'cell_km' => 2],
        'ongole' => ['name' => 'Ongole', 'state' => 'andhra_pradesh', 'city' => 'Ongole', 'wave' => 3, 'lat' => 15.5057, 'lng' => 80.0499, 'radius_km' => 5, 'cell_km' => 2],
    ],
];
