/*
|--------------------------------------------------------------------------
| REGISTRATION WIZARD CONTROLLER
|--------------------------------------------------------------------------
*/

'use strict';

/*
|--------------------------------------------------------------------------
| GLOBALS
|--------------------------------------------------------------------------
*/

let currentStepText = null;
let totalStepText = null;
let progressBar = null;

let currentStep = 1;
let totalSteps = 0;
let selectedRole = null;

let registerMap = null;
let registerMarker = null;
let serviceCircle = null;
let mapInitialized = false;

let profileStream = null;
let selfieStream = null;

/*
|--------------------------------------------------------------------------
| IMAGE SETTINGS
|--------------------------------------------------------------------------
*/

const MAX_IMAGE_SIZE =
    5 * 1024 * 1024; // 5MB

const ALLOWED_IMAGE_TYPES = [
    'image/jpeg',
    'image/jpg',
    'image/png',
    'image/webp'
];

const COMPRESSED_WIDTH = 800;
const COMPRESSED_HEIGHT = 800;

const IMAGE_QUALITY = 0.75;

                                                                                                                                                                                                                                                 

/*
|--------------------------------------------------------------------------
| STEP HELPERS
|--------------------------------------------------------------------------
*/

function getVisibleSteps() {

    return [...document.querySelectorAll('.step')]
        .filter(step =>
            !step.classList.contains('hidden-step')
        );
}

function getVisibleStepCount() {

    return getVisibleSteps().length;
}

function getVisibleStepPosition() {

    const steps = getVisibleSteps();

    const activeStep =
        document.getElementById(
            'step' + currentStep
        );

    return (
        steps.indexOf(activeStep) + 1
    );
}

function getNextVisibleStep(step) {

    let next = step + 1;

    while (next <= totalSteps) {

        const element =
            document.getElementById(
                'step' + next
            );

        if (
            element &&
            !element.classList.contains(
                'hidden-step'
            )
        ) {
            return next;
        }

        next++;
    }

    return step;
}

function getPreviousVisibleStep(step) {

    let previous = step - 1;

    while (previous >= 1) {

        const element =
            document.getElementById(
                'step' + previous
            );

        if (
            element &&
            !element.classList.contains(
                'hidden-step'
            )
        ) {
            return previous;
        }

        previous--;
    }

    return step;
}

/*
|--------------------------------------------------------------------------
| ROLE LOGIC
|--------------------------------------------------------------------------
*/

function roleUsesProfessionalStep() {

    return [
        'provider',
        'business',
        'mobile_mechanic'
    ].includes(selectedRole);
}

function toggleMechanicStep() {

    const step =
        document.getElementById(
            'step5'
        );

    if (!step) {
        return;
    }

    step.classList.toggle(
        'hidden-step',
        selectedRole !==
        'mobile_mechanic'
    );
}

function toggleProfessionalStep() {

    const step =
        document.getElementById(
            'step6'
        );

    if (!step) {
        return;
    }

    step.classList.toggle(
        'hidden-step',
        !roleUsesProfessionalStep()
    );
}

/*
|--------------------------------------------------------------------------
| STEP VALIDATION
|--------------------------------------------------------------------------
*/

function validateStep1() {

    const email =
        document.getElementById(
            'email'
        )?.value.trim() || '';

    const password =
        document.getElementById(
            'password'
        )?.value || '';

    const confirmPassword =
        document.getElementById(
            'confirm_password'
        )?.value || '';

    const emailRegex =
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!emailRegex.test(email)) {

        alert(
            'Please enter a valid email address.'
        );

        return false;
    }

    const strongPassword =
        /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/;

    if (
        !strongPassword.test(password)
    ) {

        alert(
            'Password must contain uppercase, lowercase, number and special character.'
        );

        return false;
    }

    if (
        password !== confirmPassword
    ) {

        alert(
            'Passwords do not match.'
        );

        return false;
    }

    return true;
}

function validateStep2() {

    const role =
        document.querySelector(
            'input[name="role"]:checked'
        );

    if (!role) {

        alert(
            'Please select a role.'
        );

        return false;
    }

    selectedRole = role.value;

    return true;
}

function validateStep3() {

    const lat =
        document.getElementById(
            'latitude'
        )?.value;

    const lng =
        document.getElementById(
            'longitude'
        )?.value;

    if (!lat || !lng) {

        alert(
            'Please select a location on the map.'
        );

        return false;
    }

    return true;
}

function validateStep4() {

    const uploaded =
        document.getElementById(
            'profilePhoto'
        )?.files.length || 0;

    const captured =
        document.getElementById(
            'captured_photo'
        )?.value || '';

    if (
        !uploaded &&
        !captured
    ) {

        alert(
            'Please upload or capture a profile photo.'
        );

        return false;
    }

    return true;
}

function validateStep5() {

    if (
        selectedRole !==
        'mobile_mechanic'
    ) {

        return true;
    }

    const licenceNumber =
        document.getElementById(
            'license_number'
        )?.value.trim();

    const licencePhoto =
        document.getElementById(
            'license_photo'
        )?.files.length || 0;

    const governmentId =
        document.getElementById(
            'government_id'
        )?.files.length || 0;

    const selfie =
        document.getElementById(
            'selfie_photo'
        )?.value || '';

    if (!licenceNumber) {

        alert(
            'Licence number is required.'
        );

        return false;
    }

    if (!licencePhoto) {

        alert(
            'Upload your licence document.'
        );

        return false;
    }

    if (!governmentId) {

        alert(
            'Upload government identification.'
        );

        return false;
    }

    if (!selfie) {

        alert(
            'Capture a selfie.'
        );

        return false;
    }

    return true;
}

function validateStep6() {

    if (
        !roleUsesProfessionalStep()
    ) {
        return true;
    }

    const skills =
        document.querySelectorAll(
            'input[name="skills[]"]:checked'
        );

    if (skills.length === 0) {

        alert(
            'Select at least one skill/service.'
        );

        return false;
    }

    return true;
}

function validateStep8() {

    const acceptTerms =
        document.getElementById(
            'accept_terms'
        )?.checked;

    const acceptPrivacy =
        document.getElementById(
            'accept_privacy'
        )?.checked;

    const confirmAccuracy =
        document.getElementById(
            'confirm_accuracy'
        )?.checked;

    if (!acceptTerms) {

        alert(
            'Accept the Terms of Service.'
        );

        return false;
    }

    if (!acceptPrivacy) {

        alert(
            'Accept the Privacy Policy.'
        );

        return false;
    }

    if (!confirmAccuracy) {

        alert(
            'Confirm your information.'
        );

        return false;
    }

    return true;
}

function validateCurrentStep() {

    switch (currentStep) {

        case 1:
            return validateStep1();

        case 2:
            return validateStep2();

        case 3:
            return validateStep3();

        case 4:
            return validateStep4();

        case 5:
            return validateStep5();

        case 6:
            return validateStep6();

        case 8:
            return validateStep8();

        default:
            return true;
    }
}

/*
|--------------------------------------------------------------------------
| REVIEW PAGE
|--------------------------------------------------------------------------
*/

function escapeHtml(str) {

    const div =
        document.createElement('div');

    div.textContent =
        str || '';

    return div.innerHTML;
}

function buildRegistrationReview() {

    const container =
        document.getElementById(
            'registrationReview'
        );

    if (!container) {
        return;
    }

    const firstName =
        escapeHtml(
            document.getElementById(
                'firstname'
            )?.value
        );

    const lastName =
        escapeHtml(
            document.getElementById(
                'lastname'
            )?.value
        );

    const email =
        escapeHtml(
            document.getElementById(
                'email'
            )?.value
        );

    const phone =
        escapeHtml(
            document.getElementById(
                'phone'
            )?.value
        );

    const address =
        escapeHtml(
            document.getElementById(
                'location_address'
            )?.value
        );

    const city =
        escapeHtml(
            document.getElementById(
                'city'
            )?.value
        );

    const region =
        escapeHtml(
            document.getElementById(
                'region'
            )?.value
        );

    const country =
        escapeHtml(
            document.getElementById(
                'country'
            )?.value
        );

    const latitude =
        escapeHtml(
            document.getElementById(
                'latitude'
            )?.value
        );

    const longitude =
        escapeHtml(
            document.getElementById(
                'longitude'
            )?.value
        );

    const serviceRadius =
        escapeHtml(
            document.getElementById(
                'service_radius'
            )?.value
        );

    const licenceNumber =
        escapeHtml(
            document.getElementById(
                'license_number'
            )?.value
        );

    const selectedSkills = [
        ...document.querySelectorAll(
            'input[name="skills[]"]:checked'
        )
    ]
    .map(
        item => item.value
    )
    .join(', ');

    container.innerHTML = `
        <div class="review-grid">

            <h4>
                Account Information
            </h4>

            <p>
                <strong>Name:</strong>
                ${firstName} ${lastName}
            </p>

            <p>
                <strong>Email:</strong>
                ${email}
            </p>

            <p>
                <strong>Phone:</strong>
                ${phone}
            </p>

            <p>
                <strong>Role:</strong>
                ${selectedRole || ''}
            </p>

            <hr>

            <h4>
                Location
            </h4>

            <p>
                <strong>Address:</strong>
                ${address}
            </p>

            <p>
                <strong>City:</strong>
                ${city}
            </p>

            <p>
                <strong>Region:</strong>
                ${region}
            </p>

            <p>
                <strong>Country:</strong>
                ${country}
            </p>

            <p>
                <strong>Latitude:</strong>
                ${latitude}
            </p>

            <p>
                <strong>Longitude:</strong>
                ${longitude}
            </p>

            ${
                serviceRadius
                ? `
                    <p>
                        <strong>Service Radius:</strong>
                        ${serviceRadius} km
                    </p>
                  `
                : ''
            }

            ${
                selectedSkills
                ? `
                    <p>
                        <strong>Skills:</strong>
                        ${selectedSkills}
                    </p>
                  `
                : ''
            }

            ${
                selectedRole ===
                'mobile_mechanic'
                ? `
                    <p>
                        <strong>Licence Number:</strong>
                        ${licenceNumber}
                    </p>
                  `
                : ''
            }

        </div>
    `;
}

/*
|--------------------------------------------------------------------------
| WIZARD UI
|--------------------------------------------------------------------------
*/

function updateWizard() {

    document
        .querySelectorAll('.step')
        .forEach(step => {

            step.classList.remove(
                'active'
            );

        });

    const activeStep =
        document.getElementById(
            'step' + currentStep
        );

    if (activeStep) {

        activeStep.classList.add(
            'active'
        );

    }

    const visibleSteps =
        getVisibleSteps();

    const currentPosition =
        visibleSteps.findIndex(
            step =>
                step.id ===
                'step' + currentStep
        ) + 1;

    if (currentStepText) {

        currentStepText.textContent =
            currentPosition;

    }

    if (totalStepText) {

        totalStepText.textContent =
            visibleSteps.length;

    }

    if (progressBar) {

        const percentage =
            visibleSteps.length > 0
                ? (
                    currentPosition /
                    visibleSteps.length
                  ) * 100
                : 0;

        progressBar.style.width =
            percentage + '%';
    }

    document
        .getElementById('prevBtn')
        ?.classList.toggle(
            'hidden',
            currentStep === 1
        );

    const nextBtn =
        document.getElementById(
            'nextBtn'
        );

    const submitBtn =
        document.getElementById(
            'submitBtn'
        );

    const lastVisibleStep =
        visibleSteps[
            visibleSteps.length - 1
        ];

    const isLastStep =
        lastVisibleStep &&
        lastVisibleStep.id ===
        'step' + currentStep;

    if (isLastStep) {

        nextBtn?.classList.add(
            'hidden'
        );

        submitBtn?.classList.remove(
            'hidden'
        );

    } else {

        nextBtn?.classList.remove(
            'hidden'
        );

        submitBtn?.classList.add(
            'hidden'
        );
    }

    if (currentStep === 3) {

        setTimeout(() => {

            if (
                typeof initializeRegisterMap ===
                'function'
            ) {

                initializeRegisterMap();

                if (
                    registerMap
                ) {

                    registerMap.invalidateSize();

                }
            }

        }, 250);
    }

    if (
        currentStep !== 4 &&
        typeof stopProfileCamera ===
        'function'
    ) {

        stopProfileCamera();
    }

    if (
        currentStep !== 5 &&
        typeof stopSelfieCamera ===
        'function'
    ) {

        stopSelfieCamera();
    }

    if (currentStep === 8) {

        buildRegistrationReview();

    }
}

/*
|--------------------------------------------------------------------------
| BUTTON EVENTS
|--------------------------------------------------------------------------
*/

document
.getElementById('nextBtn')
?.addEventListener(
    'click',
    function () {

        if (
            !validateCurrentStep()
        ) {
            return;
        }

        const nextStep =
            getNextVisibleStep(
                currentStep
            );

        if (
            nextStep !==
            currentStep
        ) {

            currentStep =
                nextStep;

            updateWizard();
        }
    }
);

document
.getElementById('prevBtn')
?.addEventListener(
    'click',
    function () {

        currentStep =
            getPreviousVisibleStep(
                currentStep
            );

        updateWizard();
    }
);

document
.getElementById(
    'registrationForm'
)
?.addEventListener(
    'submit',
    function () {

        const submitBtn =
            document.getElementById(
                'submitBtn'
            );

        if (submitBtn) {

            submitBtn.disabled = true;

            submitBtn.innerHTML =
                'Creating Account...';
        }
    }
);

/*
|--------------------------------------------------------------------------
| ROLE CHANGES
|--------------------------------------------------------------------------
*/

document
.querySelectorAll(
    'input[name="role"]'
)
.forEach(radio => {

    radio.addEventListener(
        'change',
        function () {

            selectedRole =
                this.value;

            toggleMechanicStep();
            toggleProfessionalStep();

            updateWizard();
        }
    );

});

/*
|--------------------------------------------------------------------------
| INITIALIZE
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'DOMContentLoaded',
    function () {

        currentStepText =
            document.getElementById(
                'currentStep'
            );

        totalStepText =
            document.getElementById(
                'totalSteps'
            );

        progressBar =
            document.getElementById(
                'progressBar'
            );

        totalSteps =
            document
            .querySelectorAll(
                '.step'
            ).length;

        const role =
            document.querySelector(
                'input[name="role"]:checked'
            );

        if (role) {

            selectedRole =
                role.value;

        }

        toggleMechanicStep();
        toggleProfessionalStep();

        updateWizard();
    }
);

/*
|--------------------------------------------------------------------------
| MAP FUNCTIONS
|--------------------------------------------------------------------------
*/

function initializeRegisterMap() {

    if (
        mapInitialized ||
        typeof L === 'undefined'
    ) {
        return;
    }

    const mapElement =
        document.getElementById(
            'registerMap'
        );

    if (!mapElement) {
        return;
    }

    mapInitialized = true;

    /*
    |--------------------------------------------------------------------------
    | ACCRA DEFAULT LOCATION
    |--------------------------------------------------------------------------
    */

    registerMap =
        L.map('registerMap')
        .setView(
            [5.6037, -0.1870],
            12
        );

    /*
    |--------------------------------------------------------------------------
    | TILE LAYER
    |--------------------------------------------------------------------------
    */

    L.tileLayer(
        'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        {
            maxZoom: 19,
            attribution:
                '&copy; OpenStreetMap Contributors'
        }
    ).addTo(registerMap);

    /*
    |--------------------------------------------------------------------------
    | MAP CLICK
    |--------------------------------------------------------------------------
    */

    registerMap.on(
        'click',
        function (event) {

            updateLocation(
                event.latlng.lat,
                event.latlng.lng
            );

        }
    );

    /*
    |--------------------------------------------------------------------------
    | AUTO CENTER TO DEVICE LOCATION
    |--------------------------------------------------------------------------
    */

    if (navigator.geolocation) {

        navigator.geolocation.getCurrentPosition(
            function (position) {

                registerMap.setView(
                    [
                        position.coords.latitude,
                        position.coords.longitude
                    ],
                    13
                );

            }
        );

    }
}

/*
|--------------------------------------------------------------------------
| UPDATE LOCATION
|--------------------------------------------------------------------------
*/

function updateLocation(lat, lng) {

    const latitudeField =
        document.getElementById(
            'latitude'
        );

    const longitudeField =
        document.getElementById(
            'longitude'
        );

    if (
        !latitudeField ||
        !longitudeField
    ) {
        return;
    }

    latitudeField.value =
        lat.toFixed(6);

    longitudeField.value =
        lng.toFixed(6);

    if (registerMarker) {

        registerMap.removeLayer(
            registerMarker
        );

    }

    registerMarker =
        L.marker(
            [lat, lng]
        ).addTo(
            registerMap
        );

    updateRadiusCircle(
        lat,
        lng
    );

    reverseGeocode(
        lat,
        lng
    );
}

/*
|--------------------------------------------------------------------------
| SERVICE RADIUS
|--------------------------------------------------------------------------
*/

function updateRadiusCircle(
    lat,
    lng
) {

    const radiusField =
        document.getElementById(
            'service_radius'
        );

    if (!radiusField) {
        return;
    }

    const radius =
        parseInt(
            radiusField.value,
            10
        ) || 25;

    if (serviceCircle) {

        registerMap.removeLayer(
            serviceCircle
        );

    }

    serviceCircle =
        L.circle(
            [lat, lng],
            {
                radius:
                    radius * 1000,
                color:
                    '#1f6feb',
                weight: 2,
                fillColor:
                    '#1f6feb',
                fillOpacity: 0.15
            }
        )
        .addTo(
            registerMap
        );
}

/*
|--------------------------------------------------------------------------
| SERVICE RADIUS SLIDER
|--------------------------------------------------------------------------
*/

document
.getElementById(
    'service_radius'
)
?.addEventListener(
    'input',
    function () {

        const radiusValue =
            document.getElementById(
                'radiusValue'
            );

        if (radiusValue) {

            radiusValue.textContent =
                this.value;

        }

        if (registerMarker) {

            const location =
                registerMarker.getLatLng();

            updateRadiusCircle(
                location.lat,
                location.lng
            );

        }
    }
);

/*
|--------------------------------------------------------------------------
| DETECT CURRENT LOCATION
|--------------------------------------------------------------------------
*/

document
.getElementById(
    'detectLocation'
)
?.addEventListener(
    'click',
    function () {

        if (
            !navigator.geolocation
        ) {

            alert(
                'Geolocation is not supported by your browser.'
            );

            return;
        }

        navigator.geolocation.getCurrentPosition(

            function (position) {

                const lat =
                    position.coords.latitude;

                const lng =
                    position.coords.longitude;

                if (registerMap) {

                    registerMap.setView(
                        [lat, lng],
                        14
                    );

                }

                updateLocation(
                    lat,
                    lng
                );

            },

            function () {

                alert(
                    'Unable to determine your location.'
                );

            }

        );
    }
);

/*
|--------------------------------------------------------------------------
| REVERSE GEOCODING
|--------------------------------------------------------------------------
*/

async function reverseGeocode(
    lat,
    lng
) {

    try {

        const response =
            await fetch(
                `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}`
            );

        if (!response.ok) {

            throw new Error(
                'Failed to retrieve address.'
            );

        }

        const data =
            await response.json();

        const addressField =
            document.getElementById(
                'location_address'
            );

        const cityField =
            document.getElementById(
                'city'
            );

        const regionField =
            document.getElementById(
                'region'
            );

        const countryField =
            document.getElementById(
                'country'
            );

        if (addressField) {

            addressField.value =
                data.display_name || '';

        }

        if (
            cityField &&
            data.address
        ) {

            cityField.value =
                data.address.city ||
                data.address.town ||
                data.address.village ||
                '';

        }

        if (
            regionField &&
            data.address
        ) {

            regionField.value =
                data.address.state ||
                data.address.county ||
                '';

        }

        if (
            countryField &&
            data.address
        ) {

            countryField.value =
                data.address.country ||
                '';

        }

    }
    catch (error) {

        console.error(
            'Reverse Geocoding Error:',
            error
        );

    }
}

/*
|--------------------------------------------------------------------------
| CLEAR LOCATION
|--------------------------------------------------------------------------
*/

document
.getElementById(
    'clearLocation'
)
?.addEventListener(
    'click',
    function () {

        if (
            registerMarker &&
            registerMap
        ) {

            registerMap.removeLayer(
                registerMarker
            );

            registerMarker = null;
        }

        if (
            serviceCircle &&
            registerMap
        ) {

            registerMap.removeLayer(
                serviceCircle
            );

            serviceCircle = null;
        }

        [
            'latitude',
            'longitude',
            'location_address',
            'city',
            'region',
            'country'
        ].forEach(id => {

            const field =
                document.getElementById(
                    id
                );

            if (field) {

                field.value = '';

            }

        });
    }
);

/*
|--------------------------------------------------------------------------
| PROFILE CAMERA
|--------------------------------------------------------------------------
*/
/*
|--------------------------------------------------------------------------
| IMAGE VALIDATION
|--------------------------------------------------------------------------
*/

function validateImageFile(file) {

    if (!file) {
        return false;
    }

    if (
        !ALLOWED_IMAGE_TYPES.includes(
            file.type
        )
    ) {

        alert(
            'Only JPG, JPEG, PNG and WEBP images are allowed.'
        );

        return false;
    }

    if (
        file.size >
        MAX_IMAGE_SIZE
    ) {

        alert(
            'Image must be smaller than 5MB.'
        );

        return false;
    }

    return true;
}

/*
|--------------------------------------------------------------------------
| IMAGE COMPRESSION
|--------------------------------------------------------------------------
*/

function compressImage(file) {

    return new Promise(
        (
            resolve,
            reject
        ) => {

            const reader =
                new FileReader();

            reader.onload =
                function (
                    event
                ) {

                    const image =
                        new Image();

                    image.onload =
                        function () {

                            let width =
                                image.width;

                            let height =
                                image.height;

                            const ratio =
                                Math.min(
                                    COMPRESSED_WIDTH / width,
                                    COMPRESSED_HEIGHT / height,
                                    1
                                );

                            width =
                                width * ratio;

                            height =
                                height * ratio;

                            const canvas =
                                document.createElement(
                                    'canvas'
                                );

                            canvas.width =
                                width;

                            canvas.height =
                                height;

                            const ctx =
                                canvas.getContext(
                                    '2d'
                                );

                            ctx.drawImage(
                                image,
                                0,
                                0,
                                width,
                                height
                            );

                            resolve(
                                canvas.toDataURL(
                                    'image/jpeg',
                                    IMAGE_QUALITY
                                )
                            );
                        };

                    image.onerror =
                        reject;

                    image.src =
                        event.target.result;
                };

            reader.onerror =
                reject;

            reader.readAsDataURL(
                file
            );
        }
    );
	
	if (
    !validateImageDimensions(
        image
    )
) {

    reject(
        'Invalid dimensions'
    );

    return;
}
}


function stopProfileCamera() {

    if (!profileStream) {
        return;
    }

    profileStream
        .getTracks()
        .forEach(track =>
            track.stop()
        );

    profileStream = null;
}

/*
|--------------------------------------------------------------------------
| OPEN PROFILE CAMERA
|--------------------------------------------------------------------------
*/
function validateVerificationUpload(
    inputId
) {

    const file =
        document.getElementById(
            inputId
        )?.files[0];

    if (!file) {
        return false;
    }

    const allowed = [
        'image/jpeg',
        'image/png',
        'application/pdf'
    ];

    if (
        !allowed.includes(
            file.type
        )
    ) {

        alert(
            'Only JPG, PNG or PDF files are allowed.'
        );

        return false;
    }

    if (
        file.size >
        10 * 1024 * 1024
    ) {

        alert(
            'File must be under 10MB.'
        );

        return false;
    }

    return true;
}
if (
    !validateVerificationUpload(
        'license_photo'
    )
) {
    return false;
}

if (
    !validateVerificationUpload(
        'government_id'
    )
) {
    return false;
}

document
.getElementById('openCamera')
?.addEventListener(
    'click',
    async function () {

        try {

            stopProfileCamera();

            profileStream =
                await navigator
                .mediaDevices
                .getUserMedia({
                    video: {
                        facingMode: 'user',
                        width: {
                            ideal: 1280
                        },
                        height: {
                            ideal: 720
                        }
                    }
                });

            const video =
                document.getElementById(
                    'profileVideo'
                );

            if (video) {

                video.srcObject =
                    profileStream;

                await video.play();
            }

        } catch (error) {

            console.error(error);

            alert(
                'Unable to access camera.'
            );
        }
    }
);

/*
|--------------------------------------------------------------------------
| CAPTURE PROFILE PHOTO
|--------------------------------------------------------------------------
*/

document
.getElementById('capturePhoto')
?.addEventListener(
    'click',
    function () {

        const video =
            document.getElementById(
                'profileVideo'
            );

        const canvas =
            document.getElementById(
                'profileCanvas'
            );

        if (
            !video ||
            !canvas
        ) {
            return;
        }

        if (
            !video.videoWidth
        ) {

            alert(
                'Camera is not ready.'
            );

            return;
        }

        const ctx =
            canvas.getContext(
                '2d'
            );

        canvas.width = 800;
		canvas.height = 600;


        ctx.drawImage(
            video,
            0,
            0,
            640,
            480
        );

        const image =
            canvas.toDataURL(
                'image/jpeg',
                0.75
            );

        const hiddenField =
            document.getElementById(
                'captured_photo'
            );

        if (hiddenField) {

            hiddenField.value =
                image;
        }

        const preview =
            document.getElementById(
                'profilePreview'
            );

        if (preview) {

            preview.src =
                image;

            preview.classList.remove(
                'hidden'
            );
        }

        stopProfileCamera();

    }
);


/*
|--------------------------------------------------------------------------
| PROFILE PHOTO FILE PREVIEW
|--------------------------------------------------------------------------
*/
document
.getElementById(
    'profilePhoto'
)
?.addEventListener(
    'change',
    async function () {

        if (
            !this.files ||
            !this.files.length
        ) {
            return;
        }

        const file =
            this.files[0];

        if (
            !validateImageFile(
                file
            )
        ) {

            this.value = '';

            return;
        }

        try {

            const compressed =
                await compressImage(
                    file
                );

            const preview =
                document.getElementById(
                    'profilePreview'
                );

            if (preview) {

                preview.src =
                    compressed;

                preview.classList.remove(
                    'hidden'
                );
            }

            const hiddenField =
                document.getElementById(
                    'captured_photo'
                );

            if (
                hiddenField
            ) {

                hiddenField.value =
                    compressed;
            }

        } catch (error) {

            console.error(
                error
            );

            alert(
                'Image processing failed.'
            );
        }
    }
);

/*
|--------------------------------------------------------------------------
| SELFIE CAMERA
|--------------------------------------------------------------------------
*/

function stopSelfieCamera() {

    if (!selfieStream) {
        return;
    }

    selfieStream
        .getTracks()
        .forEach(track =>
            track.stop()
        );

    selfieStream = null;
}

/*
|--------------------------------------------------------------------------
| OPEN SELFIE CAMERA
|--------------------------------------------------------------------------
*/

document
.getElementById(
    'openSelfieCamera'
)
?.addEventListener(
    'click',
    async function () {

        try {

            stopSelfieCamera();

            selfieStream =
                await navigator
                .mediaDevices
                .getUserMedia({
                    video: {
                        facingMode: 'user'
                    }
                });

            const video =
                document.getElementById(
                    'selfieVideo'
                );

            if (video) {

                video.srcObject =
                    selfieStream;

                await video.play();
            }

        } catch (error) {

            console.error(error);

            alert(
                'Unable to access selfie camera.'
            );
        }
    }
);

/*
|--------------------------------------------------------------------------
| CAPTURE SELFIE
|--------------------------------------------------------------------------
*/

document
.getElementById(
    'captureSelfie'
)
?.addEventListener(
    'click',
    function () {

        const video =
            document.getElementById(
                'selfieVideo'
            );

        const canvas =
            document.getElementById(
                'selfieCanvas'
            );

        if (
            !video ||
            !canvas
        ) {
            return;
        }

        if (
            !video.videoWidth
        ) {

            alert(
                'Camera is not ready.'
            );

            return;
        }

        const ctx =
            canvas.getContext(
                '2d'
            );

        canvas.width = 640;
        canvas.height = 480;

        ctx.drawImage(
            video,
            0,
            0,
            640,
            480
        );

        const image =
            canvas.toDataURL(
                'image/jpeg',
                0.75
            );

        const hiddenField =
            document.getElementById(
                'selfie_photo'
            );

        if (hiddenField) {

            hiddenField.value =
                image;
        }

        const preview =
            document.getElementById(
                'selfiePreview'
            );

        if (preview) {

            preview.src =
                image;

            preview.classList.remove(
                'hidden'
            );
        }

        stopSelfieCamera();

    }
);
function validateImageDimensions(
    image
) {

    if (
        image.width < 200 ||
        image.height < 200
    ) {

        alert(
            'Image resolution is too low.'
        );

        return false;
    }

    return true;
}


/*
|--------------------------------------------------------------------------
| CLEANUP ON PAGE EXIT
|--------------------------------------------------------------------------
*/

window.addEventListener(
    'beforeunload',
    function () {

        stopProfileCamera();
        stopSelfieCamera();

    }
);

function estimateBase64Size(
    dataUrl
) {

    return Math.round(
        (
            dataUrl.length * 3
        ) / 4
    );
}

if (
    estimateBase64Size(
        image
    ) >
    2 * 1024 * 1024
) {

    alert(
        'Captured image is too large. Please retake the photo.'
    );

    return;
}

/*
|--------------------------------------------------------------------------
| AUTO SAVE
|--------------------------------------------------------------------------
*/

const AUTO_SAVE_KEY =
    'nuahn_registration_draft';

function saveDraft() {

    const form =
        document.getElementById(
            'registrationForm'
        );

    if (!form) {
        return;
    }

    const formData =
        new FormData(form);

    const draft = {};

    formData.forEach(
        (value, key) => {

            if (
                value instanceof File
            ) {
                return;
            }

            draft[key] = value;
        }
    );

    draft.currentStep =
        currentStep;

    draft.selectedRole =
        selectedRole;

    localStorage.setItem(
        AUTO_SAVE_KEY,
        JSON.stringify(draft)
    );
}

/*
|--------------------------------------------------------------------------
| RESTORE DRAFT
|--------------------------------------------------------------------------
*/

function restoreDraft() {

    const data =
        localStorage.getItem(
            AUTO_SAVE_KEY
        );

    if (!data) {
        return;
    }

    try {

        const draft =
            JSON.parse(data);

        Object.entries(draft)
        .forEach(
            ([key, value]) => {

                const field =
                    document.querySelector(
                        `[name="${key}"]`
                    );

                if (!field) {
                    return;
                }

                if (
                    field.type ===
                    'checkbox'
                ) {

                    field.checked =
                        Boolean(value);

                } else {

                    field.value =
                        value;
                }
            }
        );

        if (
            draft.selectedRole
        ) {

            selectedRole =
                draft.selectedRole;

            toggleMechanicStep();
            toggleProfessionalStep();
        }

        if (
            draft.currentStep
        ) {

            currentStep =
                parseInt(
                    draft.currentStep,
                    10
                );
        }

    }
    catch (error) {

        console.error(
            'Draft restore failed',
            error
        );
    }
}

/*
|--------------------------------------------------------------------------
| AUTO SAVE EVENTS
|--------------------------------------------------------------------------
*/

document
.addEventListener(
    'input',
    function () {

        saveDraft();

    }
);

document
.addEventListener(
    'change',
    function () {

        saveDraft();

    }
);

document
.getElementById(
    'registrationForm'
)
?.addEventListener(
    'submit',
    function () {

        localStorage.removeItem(
            AUTO_SAVE_KEY
        );

    }
);

/*
|--------------------------------------------------------------------------
| ROLE FIELD VISIBILITY
|--------------------------------------------------------------------------
*/

function updateRoleSections() {

    const business =
        document.getElementById(
            'businessFields'
        );

    const provider =
        document.getElementById(
            'providerFields'
        );

    const mechanic =
        document.getElementById(
            'mechanicFields'
        );

    business?.classList.add(
        'hidden'
    );

    provider?.classList.add(
        'hidden'
    );

    mechanic?.classList.add(
        'hidden'
    );

    switch (
        selectedRole
    ) {

        case 'business':

            business?.classList.remove(
                'hidden'
            );

            break;

        case 'provider':

            provider?.classList.remove(
                'hidden'
            );

            break;

        case 'mobile_mechanic':

            provider?.classList.remove(
                'hidden'
            );

            mechanic?.classList.remove(
                'hidden'
            );

            break;
    }
}

toggleMechanicStep();
toggleProfessionalStep();
updateRoleSections();
updateWizard();

/*
|--------------------------------------------------------------------------
| SKILL SUMMARY
|--------------------------------------------------------------------------
*/

function updateSkillsSummary() {

    const display =
        document.getElementById(
            'skillsSummary'
        );

    if (!display) {
        return;
    }

    const selected =
        [
            ...document.querySelectorAll(
                'input[name="skills[]"]:checked'
            )
        ]
        .map(
            skill => skill.value
        );

    display.textContent =
        selected.join(', ');
}

document
.querySelectorAll(
    'input[name="skills[]"]'
)
.forEach(
    checkbox => {

        checkbox.addEventListener(
            'change',
            updateSkillsSummary
        );

    }
);

/*
|--------------------------------------------------------------------------
| SUBMIT LOCK
|--------------------------------------------------------------------------
*/

let submitting = false;


document
.getElementById(
    'registrationForm'
)
?.addEventListener(
    'submit',
    function (event) {

        if (
            submitting
        ) {

            event.preventDefault();
            return false;
        }

        submitting = true;

        const submitBtn =
            document.getElementById(
                'submitBtn'
            );

        if (submitBtn) {

            submitBtn.disabled =
                true;

            submitBtn.innerHTML =
                `
                <span class="spinner-border spinner-border-sm"></span>
                Creating Account...
                `;
        }

        localStorage.removeItem(
            AUTO_SAVE_KEY
        );
    }
);

restoreDraft();

updateRoleSections();

updateSkillsSummary();

updateWizard();